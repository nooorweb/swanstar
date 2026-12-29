<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

$user_id = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
if ($user_id <= 0) {
  header('Location: ' . BASE_URL . '../login/');
  exit();
}

$admin_display_name = isset($login_user_name) && $login_user_name !== '' ? $login_user_name : 'Admin';
$admin_panel_role = '';
$admin_panel_country = '';
if ($conn instanceof mysqli) {
  $stmt = $conn->prepare('SELECT username, role, country FROM admins WHERE id = ?');
  if ($stmt) {
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if ($row) {
      if ($admin_display_name === 'Admin' && !empty($row['username'])) {
        $admin_display_name = $row['username'];
      }
      $admin_panel_role = strtolower(trim((string) ($row['role'] ?? '')));
      $admin_panel_country = trim((string) ($row['country'] ?? ''));
    }
    $stmt->close();
  }
}
$is_god_admin = function_exists('admin_is_super_admin') ? admin_is_super_admin() : ($admin_panel_role === 'admin');
$lockedCountry = (!$is_god_admin && $admin_panel_country !== '' && strcasecmp($admin_panel_country, 'Global') !== 0)
    ? $admin_panel_country
    : '';
$agency_show_platform = in_array($admin_panel_role, ['admin', 'super_admin'], true);
$agency_show_approve = !in_array($admin_panel_role, ['bd', 'sub_admin'], true);
$agency_show_transfer = in_array($admin_panel_role, ['admin', 'super_admin'], true);

head();
?>

<style>
    :root {
      --primary: #4361ee;
      --primary-dark: #3a56d4;
      --secondary: #6c757d;
      --success: #28a745;
      --danger: #dc3545;
      --warning: #ffc107;
      --info: #17a2b8;
      --light: #f8f9fa;
      --dark: #343a40;
      --border: #e0e0e0;
      --shadow: 0 2px 10px rgba(0,0,0,0.08);
    }
    
    body {
      background-color: #f5f7fb;
    }
    .agency-mgmt .am-page-title {
      font-size: 1.5rem;
      line-height: 1.35;
      font-weight: 700;
      margin: 0 0 0.25rem;
      overflow: visible;
      color: #1e293b;
    }
    .agency-mgmt .card:hover {
      transform: none;
    }
    /* Add these CSS rules to your existing style section */

.image-preview img {
  max-width: 200px;
  max-height: 200px;
  border-radius: 8px;
  border: 2px dashed #ddd;
  padding: 5px;
  background: #f8f9fa;
}

.upload-container {
  background: #f8f9fa;
  padding: 15px;
  border-radius: 8px;
  border: 1px dashed #dee2e6;
}

.upload-container:hover {
  border-color: var(--primary);
}

.logo-preview-circle {
  width: 60px;
  height: 60px;
  border-radius: 50%;
  object-fit: cover;
  border: 2px solid var(--primary);
}

.agency-logo-container {
  position: relative;
  display: inline-block;
}

.agency-logo-container img {
  width: 60px;
  height: 60px;
  border-radius: 50%;
  object-fit: cover;
  border: 2px solid #e0e0e0;
}

.agency-logo-placeholder {
  width: 60px;
  height: 60px;
  border-radius: 50%;
  background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
  color: white;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1.5rem;
  font-weight: bold;
}
    .dashboard-header {
      background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
      color: white;
      padding: 20px 0;
      margin-bottom: 25px;
      border-radius: 0 0 10px 10px;
      box-shadow: var(--shadow);
    }
    
    .agency-mgmt .card {
      border: none;
      border-radius: 10px;
      box-shadow: var(--shadow);
      margin-bottom: 20px;
    }
    
    .card-header {
      background-color: white;
      border-bottom: 1px solid var(--border);
      padding: 15px 20px;
      border-radius: 10px 10px 0 0 !important;
      font-weight: 600;
    }
    
    .agency-card {
      border: 1px solid var(--border);
      border-radius: 8px;
      margin-bottom: 15px;
      transition: all 0.3s ease;
      background: white;
    }
    
    .agency-card:hover {
      box-shadow: var(--shadow);
    }
    
    .agency-header {
      background: var(--light);
      padding: 12px 15px;
      border-bottom: 1px solid var(--border);
      border-radius: 8px 8px 0 0;
    }
    
    .agency-body {
      padding: 15px;
    }
    
    .agency-stats {
      background: #f1f8ff;
      padding: 10px 15px;
      border-top: 1px solid var(--border);
      border-radius: 0 0 8px 8px;
      font-size: 0.9em;
    }
    
    .badge {
      padding: 6px 10px;
      border-radius: 6px;
      font-size: 0.8em;
      font-weight: 500;
    }
    
    .badge-primary { 
      background-color: var(--primary); 
      color: white;
    }
    
    .badge-success { 
      background-color: var(--success); 
      color: white;
    }
    
    .badge-warning { 
      background-color: var(--warning); 
      color: var(--dark);
    }
    
    .badge-danger { 
      background-color: var(--danger); 
      color: white;
    }
    
    .badge-info { 
      background-color: var(--info); 
      color: white;
    }
    
    .alert {
      padding: 12px 15px;
      border-radius: 8px;
      margin-bottom: 15px;
      border: none;
    }
    
    .alert-success {
      background-color: #d4edda;
      color: #155724;
    }
    
    .alert-danger {
      background-color: #f8d7da;
      color: #721c24;
    }
    
    .alert-warning {
      background-color: #fff3cd;
      color: #856404;
    }
    
    .form-section {
      background: white;
      padding: 20px;
      border-radius: 10px;
      margin-bottom: 25px;
    }
    
    .loading-spinner {
      display: inline-block;
      width: 20px;
      height: 20px;
      border: 2px solid #f3f3f3;
      border-top: 2px solid var(--primary);
      border-radius: 50%;
      animation: spin 1s linear infinite;
    }
    
    @keyframes spin {
      0% { transform: rotate(0deg); }
      100% { transform: rotate(360deg); }
    }
    
    .tab-content {
      margin-top: 20px;
    }
    
    .member-list {
      max-height: 300px;
      overflow-y: auto;
    }
    
    .member-item {
      padding: 10px;
      border-bottom: 1px solid var(--border);
      display: flex;
      justify-content: space-between;
      align-items: center;
      transition: background-color 0.2s;
    }
    
    .member-item:hover {
      background-color: var(--light);
    }
    
    .member-item:last-child {
      border-bottom: none;
    }
    
    .nav-tabs .nav-link {
      border: none;
      color: var(--secondary);
      font-weight: 500;
      padding: 12px 20px;
      border-radius: 8px 8px 0 0;
    }
    
    .nav-tabs .nav-link.active {
      background-color: white;
      color: var(--primary);
      border-bottom: 3px solid var(--primary);
    }
    
    .stats-card {
      text-align: center;
      padding: 20px;
    }
    
    .stats-number {
      font-size: 2.5rem;
      font-weight: 700;
      color: var(--primary);
      margin-bottom: 5px;
    }
    
    .stats-label {
      font-size: 0.9rem;
      color: var(--secondary);
      text-transform: uppercase;
      letter-spacing: 1px;
    }
    
    .btn {
      border-radius: 6px;
      font-weight: 500;
      padding: 8px 16px;
      transition: all 0.3s;
    }
    
    .btn-primary {
      background-color: var(--primary);
      border-color: var(--primary);
    }
    
    .agency-mgmt .btn-primary:hover {
      background-color: var(--primary-dark);
      border-color: var(--primary-dark);
    }
    
    .search-box {
      position: relative;
    }
    
    .search-box input {
      padding-left: 40px;
      border-radius: 50px;
    }
    
    .search-box i {
      position: absolute;
      left: 15px;
      top: 50%;
      transform: translateY(-50%);
      color: var(--secondary);
    }
    
    .user-avatar {
      width: 40px;
      height: 40px;
      border-radius: 50%;
      background-color: var(--primary);
      color: white;
      display: flex;
      align-items: center;
      justify-content: center;
      font-weight: bold;
    }
    
    .action-buttons .btn {
      margin-left: 5px;
    }
    
    .form-control, .form-select {
      border-radius: 6px;
      padding: 10px 15px;
    }
    
    .form-control:focus, .form-select:focus {
      border-color: var(--primary);
      box-shadow: 0 0 0 0.2rem rgba(67, 97, 238, 0.25);
    }
    
    .quick-actions {
      display: flex;
      gap: 10px;
      flex-wrap: wrap;
    }
    
    .quick-action-btn {
      flex: 1;
      min-width: 150px;
      text-align: center;
      padding: 15px;
      border-radius: 8px;
      background: white;
      border: 1px solid var(--border);
      transition: all 0.3s;
      cursor: pointer;
    }
    
    .quick-action-btn:hover {
      background: var(--primary);
      color: white;
      transform: translateY(-3px);
    }
    
    .quick-action-btn i {
      font-size: 1.75rem;
      margin-bottom: 8px;
      display: block;
      line-height: 1;
    }
    
    .dashboard-overview {
      margin-bottom: 25px;
    }
  </style>

<div class="agency-mgmt">
  <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <div>
      <h1 class="am-page-title">Agency Management</h1>
      <p class="text-muted mb-0">Create agencies instantly from this panel, manage members, and approve pending requests.</p>
    </div>
  </div>

  <div class="container-fluid">
    <!-- Success/Error Messages -->
    <div id="messageAlerts"></div>

    <!-- Dashboard Overview -->
    <div class="dashboard-overview">
      <div class="row">
        <div class="col-md-3">
          <div class="card stats-card">
            <div class="stats-number" id="totalAgencies">0</div>
            <div class="stats-label">Total Agencies</div>
          </div>
        </div>
        <div class="col-md-3">
          <div class="card stats-card">
            <div class="stats-number" id="totalMembers">0</div>
            <div class="stats-label">Total Members</div>
          </div>
        </div>
        <?php if ($agency_show_platform): ?>
        <div class="col-md-3">
          <div class="card stats-card">
            <div class="stats-number" id="totalUsers">0</div>
            <div class="stats-label">Total Users</div>
          </div>
        </div>
        <?php endif; ?>
        <div class="col-md-3">
          <div class="card stats-card">
            <div class="stats-number" id="activeToday">0</div>
            <div class="stats-label">Active Today</div>
          </div>
        </div>
      </div>
    </div>

    <!-- Quick Actions -->
    <div class="card mb-4">
      <div class="card-header">
        <h5 class="mb-0">Quick Actions</h5>
      </div>
      <div class="card-body">
        <div class="quick-actions">
          <div class="quick-action-btn" onclick="switchToTab('manage-tab')">
            <i class="mdi mdi-office-building"></i>
            <div>Manage Agencies</div>
          </div>
          <?php if ($agency_show_approve): ?>
          <div class="quick-action-btn" onclick="switchToTab('pending-tab')">
            <i class="mdi mdi-clock-outline"></i>
            <div>Pending Approvals</div>
          </div>
          <?php endif; ?>
          <div class="quick-action-btn" onclick="switchToTab('create-tab')">
            <i class="mdi mdi-plus-circle"></i>
            <div>Create Agency</div>
          </div>
          <div class="quick-action-btn" onclick="switchToTab('members-tab')">
            <i class="mdi mdi-account-group"></i>
            <div>Manage Members</div>
          </div>
          <?php if ($agency_show_platform): ?>
          <div class="quick-action-btn" onclick="loadAllUsers()">
            <i class="mdi mdi-account-multiple"></i>
            <div>View All Users</div>
          </div>
          <?php endif; ?>
          <?php if ($agency_show_approve): ?>
          <a class="quick-action-btn text-decoration-none" href="<?php echo BASE_URL; ?>pages/profile/agency_requests.php">
            <i class="mdi mdi-clipboard-check"></i>
            <div>Approve Requests</div>
          </a>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Agency Management Tabs -->
    <div class="card">
      <div class="card-header">
        <ul class="nav nav-tabs card-header-tabs" id="agencyTabs" role="tablist">
          <li class="nav-item" role="presentation">
            <button class="nav-link active" id="manage-tab" data-bs-toggle="tab" data-bs-target="#manage" type="button" role="tab">
              <i class="mdi mdi-office-building me-1"></i> Manage Agencies
            </button>
          </li>
          <?php if ($agency_show_approve): ?>
          <li class="nav-item" role="presentation">
            <button class="nav-link" id="pending-tab" data-bs-toggle="tab" data-bs-target="#pending" type="button" role="tab">
              <i class="mdi mdi-clock-outline me-1"></i> Pending Approvals
              <span class="badge bg-warning text-dark ms-1 d-none" id="pendingTabCountBadge">0</span>
            </button>
          </li>
          <?php endif; ?>
          <li class="nav-item" role="presentation">
            <button class="nav-link" id="create-tab" data-bs-toggle="tab" data-bs-target="#create" type="button" role="tab">
              <i class="mdi mdi-plus-circle me-1"></i> Create Agency
            </button>
          </li>
          <li class="nav-item" role="presentation">
            <button class="nav-link" id="members-tab" data-bs-toggle="tab" data-bs-target="#members" type="button" role="tab">
              <i class="mdi mdi-account-group me-1"></i> Manage Members
            </button>
          </li>
          <?php if ($agency_show_platform): ?>
          <li class="nav-item" role="presentation">
            <button class="nav-link" id="users-tab" data-bs-toggle="tab" data-bs-target="#users" type="button" role="tab">
              <i class="mdi mdi-account-multiple me-1"></i> All Users
            </button>
          </li>
          <?php endif; ?>
        </ul>
      </div>

      <div class="card-body">
        <div class="tab-content" id="agencyTabsContent">
          
          <!-- Create Agency Tab -->
          <div class="tab-pane fade" id="create" role="tabpanel">
            <div class="form-section">
              <h3 class="mb-2">Create Agencies</h3>
              <p class="text-muted">Select one country, then add User ID and Agency Name. Agencies created from this admin panel are created immediately — no owner message and no waiting.</p>
              
              <form id="createAgencyForm">
                <div class="row">
                  <div class="col-md-6 mb-3">
                    <label class="form-label">Country (once for this batch)</label>
                    <div class="input-group">
                      <span class="input-group-text"><i class="mdi mdi-earth"></i></span>
                      <select name="country" id="bulkCountry" class="form-select" <?php echo $lockedCountry !== '' ? 'disabled' : ''; ?>>
                        <?php if ($lockedCountry !== ''): ?>
                        <option value="<?php echo htmlspecialchars($lockedCountry, ENT_QUOTES, 'UTF-8'); ?>" selected><?php echo htmlspecialchars($lockedCountry, ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php else: ?>
                        <option value="Global" selected>Global</option>
<?php
$agencyCountryOptions = [
    'Pakistan', 'India', 'Bangladesh', 'China', 'United Arab Emirates', 'Saudi Arabia', 'Turkey',
    'Afghanistan', 'Albania', 'Algeria', 'Andorra', 'Angola', 'Antigua and Barbuda', 'Argentina',
    'Armenia', 'Australia', 'Austria', 'Azerbaijan', 'Bahamas', 'Bahrain', 'Barbados',
    'Belarus', 'Belgium', 'Belize', 'Benin', 'Bhutan', 'Bolivia', 'Bosnia and Herzegovina',
    'Botswana', 'Brazil', 'Brunei', 'Bulgaria', 'Burkina Faso', 'Burundi', 'Cabo Verde', 'Cambodia',
    'Cameroon', 'Canada', 'Central African Republic', 'Chad', 'Chile', 'Colombia', 'Comoros',
    'Congo', 'Costa Rica', 'Croatia', 'Cuba', 'Cyprus', 'Czechia', 'Democratic Republic of the Congo',
    'Denmark', 'Djibouti', 'Dominica', 'Dominican Republic', 'Ecuador', 'Egypt', 'El Salvador',
    'Equatorial Guinea', 'Eritrea', 'Estonia', 'Eswatini', 'Ethiopia', 'Fiji', 'Finland', 'France',
    'Gabon', 'Gambia', 'Georgia', 'Germany', 'Ghana', 'Greece', 'Grenada', 'Guatemala', 'Guinea',
    'Guinea-Bissau', 'Guyana', 'Haiti', 'Honduras', 'Hungary', 'Iceland', 'Indonesia',
    'Iran', 'Iraq', 'Ireland', 'Israel', 'Italy', 'Ivory Coast', 'Jamaica', 'Japan', 'Jordan',
    'Kazakhstan', 'Kenya', 'Kiribati', 'Kuwait', 'Kyrgyzstan', 'Laos', 'Latvia', 'Lebanon', 'Lesotho',
    'Liberia', 'Libya', 'Liechtenstein', 'Lithuania', 'Luxembourg', 'Madagascar', 'Malawi', 'Malaysia',
    'Maldives', 'Mali', 'Malta', 'Marshall Islands', 'Mauritania', 'Mauritius', 'Mexico', 'Micronesia',
    'Moldova', 'Monaco', 'Mongolia', 'Montenegro', 'Morocco', 'Mozambique', 'Myanmar', 'Namibia',
    'Nauru', 'Nepal', 'Netherlands', 'New Zealand', 'Nicaragua', 'Niger', 'Nigeria', 'North Korea',
    'North Macedonia', 'Norway', 'Oman', 'Palau', 'Palestine', 'Panama', 'Papua New Guinea',
    'Paraguay', 'Peru', 'Philippines', 'Poland', 'Portugal', 'Qatar', 'Romania', 'Russia', 'Rwanda',
    'Saint Kitts and Nevis', 'Saint Lucia', 'Saint Vincent and the Grenadines', 'Samoa', 'San Marino',
    'Sao Tome and Principe', 'Senegal', 'Serbia', 'Seychelles', 'Sierra Leone',
    'Singapore', 'Slovakia', 'Slovenia', 'Solomon Islands', 'Somalia', 'South Africa', 'South Korea',
    'South Sudan', 'Spain', 'Sri Lanka', 'Sudan', 'Suriname', 'Sweden', 'Switzerland', 'Syria',
    'Tajikistan', 'Tanzania', 'Thailand', 'Timor-Leste', 'Togo', 'Tonga', 'Trinidad and Tobago',
    'Tunisia', 'Turkmenistan', 'Tuvalu', 'Uganda', 'Ukraine',
    'United Kingdom', 'United States', 'Uruguay', 'Uzbekistan', 'Vanuatu', 'Vatican City', 'Venezuela',
    'Vietnam', 'Yemen', 'Zambia', 'Zimbabwe',
];
$seenAgencyCountries = ['Global' => true];
foreach ($agencyCountryOptions as $c) {
    if (isset($seenAgencyCountries[$c])) {
        continue;
    }
    $seenAgencyCountries[$c] = true;
    echo '                        <option value="' . htmlspecialchars($c, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($c, ENT_QUOTES, 'UTF-8') . "</option>\n";
}
?>
                        <?php endif; ?>
                      </select>
                    </div>
                    <div class="form-text">Select a country from the list. Do not type it manually.</div>
                  </div>
                </div>

                <div class="table-responsive mb-3">
                  <table class="table table-bordered align-middle" id="bulkAgencyTable">
                    <thead class="table-light">
                      <tr>
                        <th style="width:56px;">#</th>
                        <th>User ID</th>
                        <th style="width:110px;">Confirm</th>
                        <th>Agency Name</th>
                        <th style="width:70px;"></th>
                      </tr>
                    </thead>
                    <tbody id="bulkAgencyRows"></tbody>
                  </table>
                </div>
                <button type="button" class="btn btn-outline-primary btn-sm mb-3" onclick="addBulkAgencyRow()">
                  <i class="mdi mdi-plus"></i> Add more rows
                </button>
                  <!-- Agency Logo Upload Section -->
     <!-- Agency Logo Upload Section -->
<div class="row">
  <div class="col-md-12 mb-3">
    <label class="form-label">Agency Logo</label>
    <div class="upload-container">
      <!-- Image Preview -->
      <div class="image-preview mb-3 text-center" style="display: none;">
        <img id="logoPreview" src="#" alt="Logo Preview" class="img-thumbnail" style="max-width: 200px; max-height: 200px;">
        <button type="button" class="btn btn-sm btn-danger mt-2" onclick="removeLogo()">
          <i class="mdi mdi-close"></i> Remove Logo
        </button>
      </div>
      
      <!-- Upload Button -->
      <div class="input-group">
        <input type="file" name="agency_logo" id="agencyLogo" class="form-control" accept="image/*" onchange="previewLogo(this)">
      </div>
      <small class="form-text text-muted">Upload agency logo (JPG, PNG, GIF, Max 5MB)</small>
      
      <!-- Hardcoded URL Input -->
      <div class="mt-2">
        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="toggleHardcodedUrl()">
          <i class="mdi mdi-link"></i> Use Image URL Instead
        </button>
      </div>
      
      <div id="hardcodedUrlContainer" class="mt-2" style="display: none;">
        <label class="form-label">Image URL</label>
        <div class="input-group">
          <input type="text" id="hardcodedLogoUrl" name="logo_url" class="form-control" placeholder="https://example.com/image.jpg">
          <button type="button" class="btn btn-success" onclick="useHardcodedUrl()">
            <i class="mdi mdi-check"></i> Use URL
          </button>
        </div>
      </div>
    </div>
  </div>
</div>
                <div id="createAgencyResult" class="mb-3"></div>
                <div class="d-flex gap-2">
                  <button type="submit" class="btn btn-primary">
                    <i class="mdi mdi-plus"></i> Send Approval Request
                  </button>
                  <button type="button" class="btn btn-secondary" onclick="clearCreateForm()">
                    <i class="mdi mdi-close"></i> Clear Form
                  </button>
                </div>
              </form>
            </div>
          </div>

          <!-- Manage Agencies Tab -->
          <div class="tab-pane fade show active" id="manage" role="tabpanel">
            <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
              <h3 class="mb-0">All Agencies</h3>
              <div class="d-flex gap-2 flex-wrap align-items-center">
                <select id="agencyCountryFilter" class="form-select" style="min-width: 200px;" onchange="loadAgencies()" <?php echo $lockedCountry !== '' ? 'disabled' : ''; ?>>
                  <?php if ($lockedCountry !== ''): ?>
                  <option value="<?php echo htmlspecialchars($lockedCountry, ENT_QUOTES, 'UTF-8'); ?>" selected><?php echo htmlspecialchars($lockedCountry, ENT_QUOTES, 'UTF-8'); ?></option>
                  <?php else: ?>
                  <option value="">All countries</option>
                  <option value="Global">Global</option>
<?php
foreach ($agencyCountryOptions as $c) {
    echo '                  <option value="' . htmlspecialchars($c, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($c, ENT_QUOTES, 'UTF-8') . "</option>\n";
}
?>
                  <?php endif; ?>
                </select>
                <div class="search-box">
                  <i class="mdi mdi-magnify"></i>
                  <input type="text" id="agencySearch" class="form-control" placeholder="Search by User ID, App ID, Name, Code..." onkeyup="filterAgencies()" onkeydown="if(event.key==='Enter'){event.preventDefault();clearTimeout(searchTimeout);loadAgencies(1);}">
                </div>
                <button class="btn btn-outline-primary" onclick="loadAgencies()">
                  <i class="mdi mdi-refresh"></i> Refresh
                </button>
              </div>
            </div>
            <div class="d-flex gap-2 flex-wrap align-items-center mb-3" id="agencyUnderFilters">
              <span class="text-muted small me-1">Under:</span>
              <button type="button" class="btn btn-sm btn-primary agency-under-btn" data-under="all" onclick="setAgencyUnderFilter('all')">All</button>
              <button type="button" class="btn btn-sm btn-outline-secondary agency-under-btn" data-under="bd" onclick="setAgencyUnderFilter('bd')">BD</button>
              <button type="button" class="btn btn-sm btn-outline-secondary agency-under-btn" data-under="assistant_manager" onclick="setAgencyUnderFilter('assistant_manager')">Assistant Manager</button>
              <button type="button" class="btn btn-sm btn-outline-secondary agency-under-btn" data-under="admin" onclick="setAgencyUnderFilter('admin')">Admin</button>
              <button type="button" class="btn btn-sm btn-outline-secondary agency-under-btn" data-under="super_admin" onclick="setAgencyUnderFilter('super_admin')">Super Admin</button>
              <button type="button" class="btn btn-sm btn-outline-secondary agency-under-btn" data-under="unassigned" onclick="setAgencyUnderFilter('unassigned')">Unassigned</button>
              <button type="button" class="btn btn-sm btn-info ms-2" onclick="openTransferAllVisible()">
                <i class="mdi mdi-swap-horizontal"></i> Transfer All Visible
              </button>
            </div>
            
            <div id="agenciesList">
              <div class="text-center py-4">
                <div class="loading-spinner mx-auto mb-2"></div>
                <p>Loading agencies...</p>
              </div>
            </div>
          </div>

          <!-- Pending Approvals Tab -->
          <?php if ($agency_show_approve): ?>
          <div class="tab-pane fade" id="pending" role="tabpanel">
            <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
              <div>
                <h3 class="mb-1"><i class="mdi mdi-clock-outline me-1 text-warning"></i> Pending Agency Approvals</h3>
                <p class="text-muted mb-0">Review, approve, or reject agency creation requests submitted from BD, staff, or app users.</p>
              </div>
              <button type="button" class="btn btn-outline-primary" onclick="loadPendingApprovals()">
                <i class="mdi mdi-refresh"></i> Refresh Requests
              </button>
            </div>
            <div id="pendingApprovalsList" class="text-muted py-2">Loading...</div>
          </div>
          <?php endif; ?>

          <!-- Manage Members Tab -->
          <div class="tab-pane fade" id="members" role="tabpanel">
            <div class="row">
              <div class="col-md-6">
                <div class="card">
                  <div class="card-header">
                    <h5 class="mb-0">Add Member to Agency</h5>
                  </div>
                  <div class="card-body">
                    <form id="addMemberForm">
                      <div class="mb-3">
                        <label class="form-label">Agency ID *</label>
                        <input type="number" name="agency_id" class="form-control" placeholder="Enter agency ID" required>
                      </div>
                      <div class="mb-3">
                        <label class="form-label">Owner User ID *</label>
                        <input type="number" name="user_id" class="form-control" placeholder="Enter owner user ID" required>
                      </div>
                      <div class="mb-3">
                        <label class="form-label">Member User ID *</label>
                        <input type="number" name="member_user_id" class="form-control" placeholder="Enter member user ID" required>
                      </div>
                      <button type="submit" class="btn btn-success w-100">
                        <i class="mdi mdi-account-plus"></i> Add Member
                      </button>
                    </form>
                  </div>
                </div>
              </div>
              
              <div class="col-md-6">
                <div class="card">
                  <div class="card-header">
                    <h5 class="mb-0">Remove Member from Agency</h5>
                  </div>
                  <div class="card-body">
                    <form id="removeMemberForm">
                      <div class="mb-3">
                        <label class="form-label">Agency ID *</label>
                        <input type="number" name="agency_id" class="form-control" placeholder="Enter agency ID" required>
                      </div>
                      <div class="mb-3">
                        <label class="form-label">Owner User ID *</label>
                        <input type="number" name="user_id" class="form-control" placeholder="Enter owner user ID" required>
                      </div>
                      <div class="mb-3">
                        <label class="form-label">Member User ID *</label>
                        <input type="number" name="member_user_id" class="form-control" placeholder="Enter member user ID" required>
                      </div>
                      <button type="submit" class="btn btn-danger w-100">
                        <i class="mdi mdi-account-minus"></i> Remove Member
                      </button>
                    </form>
                  </div>
                </div>
              </div>
            </div>
            
            <div class="card mt-4">
              <div class="card-header">
                <h5 class="mb-0">View Agency Members</h5>
              </div>
              <div class="card-body">
                <form id="viewMembersForm" class="row g-3">
                  <div class="col-md-6">
                    <label class="form-label">Agency ID *</label>
                    <input type="number" name="agency_id" class="form-control" placeholder="Enter agency ID" required>
                  </div>
                  <div class="col-md-6">
                    <label class="form-label">&nbsp;</label>
                    <button type="submit" class="btn btn-primary w-100">
                      <i class="mdi mdi-account-group"></i> Load Members
                    </button>
                  </div>
                </form>
                
                <div id="membersList" class="mt-3">
                  <div class="text-center text-muted py-3">
                    Enter agency ID to view members
                  </div>
                </div>
              </div>
            </div>
          </div>

          <?php if ($agency_show_platform): ?>
          <!-- All Users Tab -->
          <div class="tab-pane fade" id="users" role="tabpanel">
            <div class="d-flex justify-content-between align-items-center mb-4">
              <h3 class="mb-0">All Users</h3>
              <div class="d-flex gap-2">
                <div class="search-box">
                  <i class="mdi mdi-magnify"></i>
                  <input type="text" id="userSearch" class="form-control" placeholder="Search users..." onkeyup="filterUsers()">
                </div>
                <button class="btn btn-outline-primary" onclick="loadAllUsers()">
                  <i class="mdi mdi-refresh"></i> Refresh
                </button>
              </div>
            </div>
            
            <div id="usersList">
              <div class="text-center py-4">
                <div class="loading-spinner mx-auto mb-2"></div>
                <p>Loading users...</p>
              </div>
            </div>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- Edit Agency Modal -->
  <div class="modal fade" id="editAgencyModal" tabindex="-1">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Edit Agency</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <form id="editAgencyForm">
            <input type="hidden" name="agency_id" id="edit_agency_id">
            <input type="hidden" name="user_id" id="edit_user_id">
            <div class="mb-3">
              <label class="form-label">Agency Name *</label>
              <input type="text" name="agency_name" id="edit_agency_name" class="form-control" required>
            </div>
            <div class="mb-3">
              <label class="form-label">Location (Country)</label>
              <input type="text" name="country" id="edit_agency_country" class="form-control" placeholder="Global or country name">
            </div>
            <div class="d-flex gap-2">
              <button type="submit" class="btn btn-primary">Update Agency</button>
              <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>

  <div class="modal fade" id="transferAgencyModal" tabindex="-1">
    <div class="modal-dialog">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="transferAgencyModalTitle">Transfer Agency Under Another User</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <form id="transferAgencyForm">
            <input type="hidden" name="agency_id" id="transfer_agency_id">
            <input type="hidden" name="transfer_mode" id="transfer_mode" value="single">
            <div class="mb-3" id="transferSingleAgencyBlock">
              <label class="form-label">Agency</label>
              <input type="text" id="transfer_agency_name" class="form-control" readonly>
            </div>
            <div class="mb-3" id="transferBulkInfoBlock" style="display:none;">
              <div class="alert alert-info mb-0 py-2">
                <strong id="transfer_bulk_count">0</strong> visible agencies will be transferred.
              </div>
            </div>
            <div class="mb-3" id="transferCurrentUnderBlock">
              <label class="form-label">Current Under</label>
              <input type="text" id="transfer_current_under" class="form-control" readonly>
            </div>
            <div class="mb-3">
              <label class="form-label">Scope</label>
              <div class="form-check">
                <input class="form-check-input" type="radio" name="transfer_scope_ui" id="transfer_scope_one" value="single" checked onchange="setTransferScope('single')">
                <label class="form-check-label" for="transfer_scope_one">Only this agency</label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="radio" name="transfer_scope_ui" id="transfer_scope_all" value="bulk" onchange="setTransferScope('bulk')">
                <label class="form-check-label" for="transfer_scope_all">All currently visible agencies</label>
              </div>
            </div>
            <div class="mb-3">
              <label class="form-label">Target Role *</label>
              <select name="target_role" id="transfer_target_role" class="form-control" required>
                <option value="assistant_manager">Assistant Manager</option>
                <option value="manager">Manager</option>
                <option value="admin">Admin</option>
                <option value="super_admin">Super Admin</option>
                <option value="bd">BD</option>
              </select>
            </div>
            <div class="mb-3">
              <label class="form-label">Target User / Staff ID *</label>
              <input type="number" name="target_staff_id" id="transfer_target_staff_id" class="form-control" placeholder="Enter target user/staff ID" required>
              <small class="text-muted">Agency owner same rahega. Sirf under assignment change hogi.</small>
            </div>
            <div class="d-flex gap-2">
              <button type="submit" class="btn btn-primary" id="transferSubmitBtn">Transfer Agency</button>
              <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>

  <!-- User Details Modal -->
  <div class="modal fade" id="userDetailsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">User Details</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body" id="userDetailsContent">
          <!-- User details will be loaded here -->
        </div>
      </div>
    </div>
  </div>
</div>

<script>
    function getAdminApiBase() {
      const cfg = window.ADMIN_APP_CONFIG || {};
      let base = (cfg.apiBaseUrl || window.location.origin || '').replace(/\/$/, '');
      const host = (window.location.hostname || '').toLowerCase();
      // Admin UI on fairystarvoice.online must hit API host (CORS is allowed there).
      if (host.includes('sukoonstarlive') || !base) {
        base = 'https://fairystarvoice.online';
      }
      return base + '/';
    }
    const BASE_URL = getAdminApiBase();
    const PANEL_ADMIN_ID = <?php echo (int) $user_id; ?>;
    const PANEL_ADMIN_ROLE = <?php echo json_encode($admin_panel_role, JSON_UNESCAPED_UNICODE); ?>;
    const LOCKED_COUNTRY = <?php echo json_encode($lockedCountry, JSON_UNESCAPED_UNICODE); ?>;
    const CAN_TRANSFER_AGENCY = <?php echo $agency_show_transfer ? 'true' : 'false'; ?>;
    function appendPanelActor(formData) {
      if (PANEL_ADMIN_ID > 0) {
        formData.append('created_by_admin_id', String(PANEL_ADMIN_ID));
        formData.append('admin_id', String(PANEL_ADMIN_ID));
      }
      if (PANEL_ADMIN_ROLE) {
        formData.append('created_by_role', PANEL_ADMIN_ROLE);
        formData.append('actor_role', PANEL_ADMIN_ROLE);
      }
    }
    console.log('Agency API base:', BASE_URL);

    function agencyFetchErrorMessage(error) {
      const msg = (error && error.message) ? String(error.message) : 'Network error';
      if (/failed to fetch|networkerror|load failed/i.test(msg)) {
        return 'Failed to reach agency API (' + BASE_URL + '). Check CORS / network, then retry.';
      }
      return msg;
    }

    // Show alert message
    function showAlert(message, type = 'success') {
      const localBox = document.getElementById('createAgencyResult');
      if (localBox) {
        localBox.innerHTML = `<div class="alert alert-${type} alert-dismissible fade show">${message}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>`;
        localBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
      const alertsDiv = document.getElementById('messageAlerts');
      if (!alertsDiv) {
        if (!localBox) alert(message.replace(/<br>/g, '\n').replace(/<[^>]+>/g, ''));
        return;
      }
      const alertDiv = document.createElement('div');
      alertDiv.className = `alert alert-${type} alert-dismissible fade show`;
      alertDiv.innerHTML = `${message}<button type="button" class="btn-close" data-bs-dismiss="alert"></button>`;
      alertsDiv.prepend(alertDiv);
      setTimeout(() => alertDiv.remove(), 12000);
    }

    function addBulkAgencyRow(userId = '', name = '') {
      const tbody = document.getElementById('bulkAgencyRows');
      if (!tbody) return;
      const n = tbody.children.length + 1;
      const tr = document.createElement('tr');
      tr.innerHTML = `
        <td class="text-muted bulk-row-num">${n}</td>
        <td>
          <input type="text" class="form-control bulk-user-id" placeholder="Host user ID (not Super Admin ID)" value="${userId}" onblur="confirmBulkUser(this)">
          <div class="bulk-user-confirm form-text mt-1"></div>
        </td>
        <td class="text-center"><button type="button" class="btn btn-sm btn-outline-primary" onclick="confirmBulkUser(this)">Confirm</button></td>
        <td><input type="text" class="form-control bulk-agency-name" placeholder="Agency name" value="${name}"></td>
        <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" onclick="removeBulkAgencyRow(this)">&times;</button></td>
      `;
      tbody.appendChild(tr);
    }
    function removeBulkAgencyRow(btn) {
      const tbody = document.getElementById('bulkAgencyRows');
      if (tbody.children.length <= 1) return;
      btn.closest('tr').remove();
      [...tbody.querySelectorAll('.bulk-row-num')].forEach((el, i) => { el.textContent = i + 1; });
    }
    function collectBulkAgencies() {
      const rows = [];
      document.querySelectorAll('#bulkAgencyRows tr').forEach(tr => {
        const user_id = (tr.querySelector('.bulk-user-id')?.value || '').trim();
        const agency_name = (tr.querySelector('.bulk-agency-name')?.value || '').trim();
        if (user_id || agency_name) rows.push({ user_id, agency_name });
      });
      return rows;
    }
    async function confirmBulkUser(el) {
      const tr = el.closest('tr');
      if (!tr) return;
      const input = tr.querySelector('.bulk-user-id');
      const box = tr.querySelector('.bulk-user-confirm');
      const userId = (input?.value || '').trim();
      if (!box) return;
      if (!userId) {
        box.innerHTML = '';
        return;
      }
      box.innerHTML = 'Checking…';
      try {
        const formData = new FormData();
        formData.append('action', 'confirm_user');
        formData.append('user_id', userId);
        if (PANEL_ADMIN_ID > 0) {
          formData.append('created_by_admin_id', String(PANEL_ADMIN_ID));
        }
        if (PANEL_ADMIN_ROLE) {
          formData.append('created_by_role', PANEL_ADMIN_ROLE);
          formData.append('actor_role', PANEL_ADMIN_ROLE);
        }
        const controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
        const timer = controller ? setTimeout(function () { controller.abort(); }, 12000) : null;
        const response = await fetch(BASE_URL + 'agency_manager.php', {
          method: 'POST',
          body: formData,
          credentials: 'include',
          signal: controller ? controller.signal : undefined
        });
        if (timer) clearTimeout(timer);
        const result = await response.json();
        const c = result.confirm || {};
        const u = result.data || {};
        if (result.status !== 'success' || !u.id) {
          box.innerHTML = '<span class="text-danger">' + escapeHtml(result.message || 'User not found') + '</span>';
          return;
        }
        const ok = !!result.can_assign;
        const who = escapeHtml(u.name || u.username || '') + ' · ID ' + escapeHtml(String(u.id)) + ' · ' + escapeHtml(u.country || 'N/A');
        box.innerHTML = '<span class="' + (ok ? 'text-success' : 'text-danger') + '">' +
          (ok ? 'OK — agency owner: ' : '') + who +
          (ok ? '' : ' — ' + escapeHtml(result.message || '')) +
          '</span>';
        if (c.is_self && !c.can_assign && !c.allow_self) {
          box.innerHTML = '<span class="text-danger">Ye Super Admin / staff ki apni ID hai. Host user ID dalo.</span>';
        }
      } catch (e) {
        box.innerHTML = '<span class="text-danger">' + escapeHtml(agencyFetchErrorMessage(e)) + '</span>';
      }
    }

    async function parseAgencyResponse(response) {
      const text = await response.text();
      try { return JSON.parse(text); } catch (e) {
        const m = text.match(/\{[\s\S]*\}/);
        if (m) return JSON.parse(m[0]);
        throw new Error('Invalid server response. Refresh the agency list to check if they were created.');
      }
    }

    for (let i = 0; i < 5; i++) addBulkAgencyRow();

    // Utility functions
    function escapeHtml(text) {
      console.log('escapeHtml called with:', text);
      const div = document.createElement('div');
      div.textContent = text;
      return div.innerHTML;
    }
    
    function formatDate(dateString) {
      console.log('formatDate called with:', dateString);
      const date = new Date(dateString);
      const formatted = date.toLocaleDateString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
      });
      console.log('Formatted date:', formatted);
      return formatted;
    }

    // Switch to specific tab
    function switchToTab(tabId) {
      console.log('switchToTab called with:', tabId);
      const tab = new bootstrap.Tab(document.getElementById(tabId));
      tab.show();
      console.log('Tab switched to:', tabId);
    }

    // Logo handling functions
    function previewLogo(input) {
      console.log('previewLogo called with input:', input);
      const preview = document.getElementById('logoPreview');
      const previewContainer = preview.parentElement;
      console.log('Preview element:', preview);
      console.log('Preview container:', previewContainer);
      
      if (input.files && input.files[0]) {
        console.log('File selected:', input.files[0]);
        const reader = new FileReader();
        
        reader.onload = function(e) {
          console.log('FileReader loaded, result:', e.target.result.substring(0, 50) + '...');
          preview.src = e.target.result;
          previewContainer.style.display = 'block';
          console.log('Preview updated and container shown');
        }
        
        reader.readAsDataURL(input.files[0]);
      }
    }

    function removeLogo() {
      console.log('removeLogo called');
      const input = document.getElementById('agencyLogo');
      const preview = document.getElementById('logoPreview');
      const previewContainer = preview.parentElement;
      const urlInput = document.getElementById('hardcodedLogoUrl');
      
      console.log('Elements found:', { input, preview, previewContainer, urlInput });
      
      input.value = '';
      if (urlInput) urlInput.value = '';
      preview.src = '#';
      previewContainer.style.display = 'none';
      console.log('Logo removed and inputs cleared');
    }

    function toggleHardcodedUrl() {
      console.log('toggleHardcodedUrl called');
      const container = document.getElementById('hardcodedUrlContainer');
      console.log('Container element:', container);
      container.style.display = container.style.display === 'none' ? 'block' : 'none';
      console.log('Container display toggled to:', container.style.display);
    }

    function useHardcodedUrl() {
      console.log('useHardcodedUrl called');
      const url = document.getElementById('hardcodedLogoUrl').value;
      const preview = document.getElementById('logoPreview');
      const previewContainer = preview.parentElement;
      
      console.log('URL input value:', url);
      console.log('Preview element:', preview);
      
      if (url) {
        console.log('Setting preview URL:', url);
        preview.src = url;
        previewContainer.style.display = 'block';
        
        // Clear file input
        document.getElementById('agencyLogo').value = '';
        console.log('File input cleared');
      } else {
        console.log('No URL provided');
      }
    }

    // Load dashboard statistics
    async function loadDashboardStats() {
      console.log('loadDashboardStats called');
      try {
        const formData = new FormData();
        formData.append('action', 'get_stats');
        appendPanelActor(formData);
        console.log('FormData prepared:', { action: 'get_stats' });
        
        const response = await fetch(BASE_URL + 'agency_manager.php', {
          method: 'POST',
          body: formData
        });
        console.log('Fetch response received:', response.status);
        
        const result = await response.json();
        console.log('Response JSON parsed:', result);
        
        if (result.status === 'success') {
          console.log('Stats data:', result.data);
          document.getElementById('totalAgencies').textContent = result.data.total_agencies;
          document.getElementById('totalMembers').textContent = result.data.total_members;
          const totalUsersEl = document.getElementById('totalUsers');
          if (totalUsersEl) totalUsersEl.textContent = result.data.total_users;
          document.getElementById('activeToday').textContent = result.data.active_today;
          console.log('Stats updated in DOM');
        } else {
          console.log('Failed to load stats:', result.message);
        }
      } catch (error) {
        console.error('Error loading stats:', error);
      }
    }

    // Search user for agency creation
    async function searchUserForAgency() {
      console.log('searchUserForAgency called');
      const userId = document.querySelector('input[name="user_id"]').value;
      const userInfoDiv = document.getElementById('userInfo');
      
      console.log('User ID input:', userId);
      console.log('User info div:', userInfoDiv);
      
      if (!userId) {
        console.log('No user ID provided');
        userInfoDiv.innerHTML = '<div class="alert alert-warning">Please enter a user ID</div>';
        return;
      }
      
      try {
        userInfoDiv.innerHTML = '<div class="text-center"><div class="loading-spinner"></div> Searching user...</div>';
        console.log('Loading spinner shown');
        
        const formData = new FormData();
        formData.append('action', 'get_user');
        formData.append('user_id', userId);
        console.log('FormData prepared:', { action: 'get_user', user_id: userId });
        
        const response = await fetch(BASE_URL + 'agency_manager.php', {
          method: 'POST',
          body: formData
        });
        console.log('Fetch response received:', response.status);
        
        const result = await response.json();
        console.log('Response JSON parsed:', result);
        
        if (result.status === 'success') {
          const user = result.data;
          console.log('User found:', user);
          userInfoDiv.innerHTML = `
            <div class="alert alert-success">
              <strong>User Found:</strong> ${escapeHtml(user.username)} (${escapeHtml(user.email)})<br>
              <small>Joined: ${formatDate(user.created_at)} | Country: ${user.country || 'N/A'}</small>
            </div>
          `;
          console.log('User info displayed in DOM');
        } else {
          console.log('User not found or error:', result.message);
          userInfoDiv.innerHTML = `<div class="alert alert-danger">${result.message}</div>`;
        }
      } catch (error) {
        console.error('Error searching user:', error);
        userInfoDiv.innerHTML = `<div class="alert alert-danger">Error: ${error.message}</div>`;
      }
    }

    // Create Agency Form with logo support
    document.getElementById('createAgencyForm').addEventListener('submit', async function(e) {
      e.preventDefault();
      const agencies = collectBulkAgencies();
      if (!agencies.length) {
        showAlert('Enter at least one User ID and Agency Name', 'danger');
        return;
      }
      const incomplete = agencies.find(a => !a.user_id || !a.agency_name);
      if (incomplete) {
        showAlert('Each filled row needs both User ID and Agency Name', 'danger');
        return;
      }
      const country = (LOCKED_COUNTRY || document.getElementById('bulkCountry')?.value || 'Global').trim() || 'Global';
      const formData = new FormData();
      formData.append('action', 'create_bulk');
      formData.append('country', country);
      formData.append('agencies', JSON.stringify(agencies));
      if (PANEL_ADMIN_ID > 0) {
        formData.append('created_by_admin_id', String(PANEL_ADMIN_ID));
        formData.append('from_panel', '1');
      }
      if (PANEL_ADMIN_ROLE) {
        formData.append('created_by_role', PANEL_ADMIN_ROLE);
        formData.append('actor_role', PANEL_ADMIN_ROLE);
      }

      const submitBtn = this.querySelector('button[type="submit"]');
      const originalText = submitBtn ? submitBtn.innerHTML : '';
      try {
        if (submitBtn) {
          submitBtn.innerHTML = 'Creating...';
          submitBtn.disabled = true;
        }
        const response = await fetch(BASE_URL + 'agency_manager.php', {
          method: 'POST',
          body: formData,
          credentials: 'include'
        });
        const result = await parseAgencyResponse(response);
        const failed = result.data?.failed || [];
        const created = result.data?.created || [];
        const failHtml = failed.map(f => (f.user_id || '') + ': ' + (f.message || '')).join('<br>');
        if (result.status === 'success' || created.length) {
          showAlert(
            (result.message || 'Agencies created') + (failHtml ? '<br>' + failHtml : ''),
            failed.length ? 'warning' : 'success'
          );
          document.getElementById('bulkAgencyRows').innerHTML = '';
          for (let i = 0; i < 5; i++) addBulkAgencyRow();
          if (typeof loadPendingApprovals === 'function') loadPendingApprovals();
          if (typeof loadAgencies === 'function') loadAgencies();
          if (typeof loadDashboardStats === 'function') loadDashboardStats();
        } else {
          showAlert((result.message || 'Create failed') + (failHtml ? '<br>' + failHtml : ''), 'danger');
        }
      } catch (error) {
        showAlert(agencyFetchErrorMessage(error), 'danger');
      } finally {
        if (submitBtn) {
          submitBtn.innerHTML = originalText;
          submitBtn.disabled = false;
        }
      }
    });

    // Load all pending agency creation approvals
    async function loadPendingApprovals() {
      const box = document.getElementById('pendingApprovalsList');
      const badge = document.getElementById('pendingTabCountBadge');
      if (!box) return;
      box.innerHTML = '<div class="text-center py-4"><div class="loading-spinner mx-auto mb-2"></div><p class="text-muted">Loading pending requests...</p></div>';
      try {
        const formData = new FormData();
        formData.append('action', 'get_pending_creations');
        formData.append('status', 'pending');
        appendPanelActor(formData);
        const response = await fetch(BASE_URL + 'agency_manager.php', {
          method: 'POST',
          body: formData,
          credentials: 'include'
        });
        const result = await parseAgencyResponse(response);
        const rows = result.data || [];
        if (result.status !== 'success' || !rows.length) {
          box.innerHTML = '<div class="alert alert-light text-center py-4 border text-muted"><i class="mdi mdi-check-circle-outline text-success me-1"></i> No pending agency requests.</div>';
          if (badge) {
            badge.textContent = '0';
            badge.classList.add('d-none');
          }
          return;
        }
        if (badge) {
          badge.textContent = rows.length;
          badge.classList.remove('d-none');
        }
        box.innerHTML = '<div class="table-responsive"><table class="table table-sm table-bordered align-middle mb-0"><thead class="table-light"><tr><th>Agency</th><th>Code</th><th>Owner</th><th>Submitted by</th><th>When</th><th>Status</th><th>Actions</th></tr></thead><tbody>' +
          rows.map(function (row) {
            const rid = Number(row.request_id || 0);
            return '<tr>' +
              '<td>' + escapeHtml(row.agency_name || '') + '</td>' +
              '<td>' + escapeHtml(row.agency_code || '') + '</td>' +
              '<td>' + escapeHtml(String(row.owner_id || row.owner_unique_id || row.owner_user_id || '')) + '</td>' +
              '<td>' + escapeHtml(row.submitted_by || row.created_by_role || '') + '</td>' +
              '<td><small>' + escapeHtml(row.created_at || '') + '</small></td>' +
              '<td><span class="badge bg-warning text-dark">Pending</span></td>' +
              '<td>' +
                '<button type="button" class="btn btn-success btn-sm me-1" onclick="decidePendingCreation(' + rid + ',\'approve\')">Approve</button>' +
                '<button type="button" class="btn btn-outline-danger btn-sm" onclick="decidePendingCreation(' + rid + ',\'reject\')">Reject</button>' +
              '</td>' +
              '</tr>';
          }).join('') +
          '</tbody></table></div>';
      } catch (e) {
        box.innerHTML = '<div class="text-danger">Could not load pending approvals.</div>';
      }
    }

    async function decidePendingCreation(requestId, kind) {
      const label = kind === 'approve' ? 'approve and create' : 'reject';
      if (!confirm('Are you sure you want to ' + label + ' request #' + requestId + '?')) {
        return;
      }
      try {
        const formData = new FormData();
        formData.append('action', kind === 'approve' ? 'approve_agency_creation' : 'reject_agency_creation');
        formData.append('request_id', String(requestId));
        const response = await fetch(BASE_URL + 'agency_manager.php', {
          method: 'POST',
          body: formData,
          credentials: 'include'
        });
        const result = await parseAgencyResponse(response);
        showAlert(result.message || (result.status === 'success' ? 'Done' : 'Failed'), result.status === 'success' ? 'success' : 'danger');
        if (typeof loadPendingApprovals === 'function') loadPendingApprovals();
        if (typeof loadAgencies === 'function') loadAgencies();
        if (typeof loadDashboardStats === 'function') loadDashboardStats();
      } catch (error) {
        showAlert(error.message || 'Network error', 'danger');
      }
    }

    async function loadAgencies(page = 1) {
      console.log('loadAgencies called');
      const agenciesList = document.getElementById('agenciesList');
      console.log('Agencies list element:', agenciesList);
      
      try {
        agenciesList.innerHTML = `
          <div class="text-center py-4">
            <div class="loading-spinner mx-auto mb-2"></div>
            <p>Loading agencies...</p>
          </div>
        `;
        console.log('Loading spinner displayed');
        
        const formData = new FormData();
        formData.append('action', 'get_all');
        appendPanelActor(formData);
        formData.append('page', page);
        
        const searchTerm = (document.getElementById('agencySearch')?.value || '').trim();
        if (searchTerm) formData.append('search', searchTerm);
        formData.append('tab_role', agencyUnderFilter || 'all');
        
        const countryFilter = (LOCKED_COUNTRY || document.getElementById('agencyCountryFilter')?.value || '').trim();
        if (countryFilter) {
          formData.append('filter_country', countryFilter);
          formData.append('country', countryFilter);
          formData.append('exact_country', '1');
        }
        console.log('FormData prepared:', { action: 'get_all', page, tab_role: agencyUnderFilter || 'all', search: searchTerm, country: countryFilter || 'all' });
        
        console.log('Making fetch request to:', BASE_URL + 'agency_manager.php');
        const response = await fetch(BASE_URL + 'agency_manager.php', {
          method: 'POST',
          body: formData
        });
        console.log('Fetch response received. Status:', response.status);
        
        const result = await response.json();
        console.log('Response JSON parsed:', result);
        
        if (result.status === 'success') {
          console.log('Number of agencies:', result.data.agencies.length);
          if (result.data.agencies.length === 0) {
            console.log('No agencies found');
            agenciesList.innerHTML = `
              <div class="alert alert-info text-center">
                <i class="mdi mdi-information me-2"></i>No agencies found${countryFilter ? ' for ' + escapeHtml(countryFilter) : ''}.
              </div>
            `;
            fillAgencyCountryOptions(result.data.countries || []);
          } else {
            let html = '';
            console.log('Building agencies HTML...');
            result.data.agencies.forEach(agency => {
              console.log('Processing agency:', agency.agency_name, agency.id);
              const underRole = String(agency.created_by_role || '').trim().toLowerCase();
              const underId = Number(agency.created_by_admin_id || 0);
              const underKey = (!underId || underRole === '' || underRole === 'owner' || underRole === 'unassigned')
                ? 'unassigned'
                : underRole;
              html += `
  <div class="agency-card" data-agency-id="${agency.id}" data-agency-name="${escapeHtml(agency.agency_name).toLowerCase()}" data-owner="${escapeHtml(agency.owner_username).toLowerCase()}" data-country="${escapeHtml(agency.location || agency.country || 'Global').toLowerCase()}" data-under="${escapeHtml(underKey)}" data-under-id="${underId}">
    <div class="agency-header d-flex justify-content-between align-items-center">
      <div class="d-flex align-items-center">
        ${agency.logo_url ? 
          `<div class="agency-logo-container me-2">
<img src="${agency.logo_url}" 
         alt="Logo" 
         class="logo-preview-circle"
         onerror="this.onerror=null; this.src='https://via.placeholder.com/60?text=Agency';">          </div>` : 
          `<div class="agency-logo-placeholder me-2">
            ${agency.agency_name.charAt(0).toUpperCase()}
          </div>`
        }
        <div>
          <strong>${escapeHtml(agency.agency_name)}</strong>
          <span class="badge badge-primary ms-2">Code: ${agency.agency_code}</span>
        </div>
      </div>
      <small class="text-muted">
        <i class="mdi mdi-calendar me-1"></i>${formatDate(agency.created_at)}
      </small>
    </div>
    
    <div class="agency-body">
      <div class="row">
        <div class="col-md-6">
          <p><i class="mdi mdi-account me-2"></i><strong>Owner:</strong> ${escapeHtml(agency.owner_username)} (User ID: ${agency.user_id}${agency.owner_unique_id && String(agency.owner_unique_id) !== String(agency.user_id) ? ` · App ID: ${escapeHtml(agency.owner_unique_id)}` : ''})</p>
          <p><i class="mdi mdi-email me-2"></i><strong>Email:</strong> ${escapeHtml(agency.owner_email)}</p>
        </div>
        <div class="col-md-6">
          <p><i class="mdi mdi-source-branch me-2"></i><strong>Under:</strong> ${escapeHtml(agency.created_by_role || 'unassigned')} (${agency.created_by_admin_id || 0})</p>
          <p><i class="mdi mdi-account-group me-2"></i><strong>Members:</strong> ${agency.member_count}</p>
          <p><i class="mdi mdi-diamond-stone me-2"></i><strong>Donation:</strong> ${Number(agency.donation || agency.total_donation || agency.total_diamond_coins || 0).toLocaleString()}</p>
          <p><i class="mdi mdi-calendar-clock me-2"></i><strong>This month:</strong> ${Number(agency.period_15_days_diamond_coins || 0).toLocaleString()}</p>
          <p><i class="mdi mdi-card-account-details me-2"></i><strong>Agency ID:</strong> ${agency.id}</p>
          <p><i class="mdi mdi-earth me-2"></i><strong>Location:</strong> ${escapeHtml(agency.location || agency.country || 'Global')}</p>
        </div>
      </div>
    </div>
    
    <div class="agency-stats d-flex justify-content-between align-items-center">
      <span>
        <button class="btn btn-sm btn-outline-primary" onclick="viewAgencyMembers(${agency.id})">
          <i class="mdi mdi-account-group"></i> View Members
        </button>
      </span>
      <span class="action-buttons">
        <button class="btn btn-sm btn-outline-warning" onclick="editAgency('${agency.id}', '${agency.user_id}', '${escapeHtml(agency.agency_name).replace(/'/g, "\\'")}', '${escapeHtml(agency.location || agency.country || 'Global').replace(/'/g, "\\'")}')">
          <i class="mdi mdi-pencil"></i> Edit
        </button>
        ${CAN_TRANSFER_AGENCY ? `<button class="btn btn-sm btn-outline-info ms-1" onclick="openTransferAgency('${agency.id}', '${escapeHtml(agency.agency_name).replace(/'/g, "\\'")}', '${escapeHtml(agency.created_by_role || 'unassigned').replace(/'/g, "\\'")}', '${agency.created_by_admin_id || 0}')">
          <i class="mdi mdi-swap-horizontal"></i> Transfer
        </button>` : ''}
        <button class="btn btn-sm btn-outline-danger ms-1" onclick="deleteAgency(${agency.id}, ${agency.user_id})">
          <i class="mdi mdi-delete"></i> Delete
        </button>
      </span>
    </div>
  </div>
`;
            });
            if (result.data.total_pages > 1) {
              html += `
                <div class="d-flex justify-content-between align-items-center mt-3 mb-3">
                  <button class="btn btn-outline-primary btn-sm" onclick="loadAgencies(${page - 1})" ${page <= 1 ? 'disabled' : ''}>Previous</button>
                  <span>Page ${result.data.current_page} of ${result.data.total_pages} (Total: ${result.data.total_agencies})</span>
                  <button class="btn btn-outline-primary btn-sm" onclick="loadAgencies(${page + 1})" ${page >= result.data.total_pages ? 'disabled' : ''}>Next</button>
                </div>
              `;
            }
            agenciesList.innerHTML = html;
            console.log('Agencies HTML inserted into DOM');
            fillAgencyCountryOptions(result.data.countries || []);
          }
        } else {
          console.log('Failed to load agencies:', result.message);
          agenciesList.innerHTML = `
            <div class="alert alert-danger text-center">
              <i class="mdi mdi-alert me-2"></i>Failed to load agencies: ${result.message}
            </div>
          `;
        }
      } catch (error) {
        console.error('Error loading agencies:', error);
        agenciesList.innerHTML = `
          <div class="alert alert-danger text-center">
            <i class="mdi mdi-alert me-2"></i>Network error: ${error.message}
          </div>
        `;
      }
    }

    function fillAgencyCountryOptions(countries) {
      const sel = document.getElementById('agencyCountryFilter');
      if (!sel || !countries || !countries.length) return;
      const current = sel.value;
      const existing = {};
      Array.from(sel.options).forEach(opt => { existing[opt.value.toLowerCase()] = true; });
      countries.forEach(c => {
        const name = String(c || '').trim();
        if (!name || existing[name.toLowerCase()]) return;
        existing[name.toLowerCase()] = true;
        const opt = document.createElement('option');
        opt.value = name;
        opt.textContent = name;
        sel.appendChild(opt);
      });
      if (current) sel.value = current;
    }

    let agencyUnderFilter = 'all';

    function setAgencyUnderFilter(key) {
      agencyUnderFilter = String(key || 'all').toLowerCase();
      document.querySelectorAll('.agency-under-btn').forEach(btn => {
        const active = (btn.getAttribute('data-under') || '') === agencyUnderFilter;
        btn.classList.toggle('btn-primary', active);
        btn.classList.toggle('btn-outline-secondary', !active);
      });
      filterAgencies();
    }

    // Filter agencies by search term + Under role via backend
    let searchTimeout = null;
    function filterAgencies() {
      console.log('filterAgencies (debounced) called');
      clearTimeout(searchTimeout);
      searchTimeout = setTimeout(() => {
        loadAgencies(1);
      }, 500);
    }

    // Edit Agency
    function editAgency(agencyId, userId, agencyName, agencyCountry) {
      console.log('editAgency called:', { agencyId, userId, agencyName, agencyCountry });
      document.getElementById('edit_agency_id').value = agencyId;
      document.getElementById('edit_user_id').value = userId;
      document.getElementById('edit_agency_name').value = agencyName;
      document.getElementById('edit_agency_country').value = agencyCountry || 'Global';
      
      console.log('Edit form populated with values');
      
      const modal = new bootstrap.Modal(document.getElementById('editAgencyModal'));
      modal.show();
      console.log('Edit modal shown');
    }

    function getVisibleAgencyIds() {
      const ids = [];
      document.querySelectorAll('#agenciesList .agency-card').forEach((card) => {
        if (card.style.display === 'none') return;
        const id = parseInt(card.getAttribute('data-agency-id') || '0', 10);
        if (id > 0) ids.push(id);
      });
      return ids;
    }

    function setTransferScope(mode) {
      const isBulk = mode === 'bulk';
      document.getElementById('transfer_mode').value = isBulk ? 'bulk' : 'single';
      document.getElementById('transfer_scope_one').checked = !isBulk;
      document.getElementById('transfer_scope_all').checked = isBulk;
      document.getElementById('transferSingleAgencyBlock').style.display = isBulk ? 'none' : 'block';
      document.getElementById('transferCurrentUnderBlock').style.display = isBulk ? 'none' : 'block';
      document.getElementById('transferBulkInfoBlock').style.display = isBulk ? 'block' : 'none';
      document.getElementById('transferAgencyModalTitle').textContent = isBulk
        ? 'Transfer All Visible Agencies'
        : 'Transfer Agency Under Another User';
      document.getElementById('transferSubmitBtn').textContent = isBulk
        ? 'Transfer All Visible'
        : 'Transfer Agency';
      if (isBulk) {
        const ids = getVisibleAgencyIds();
        document.getElementById('transfer_bulk_count').textContent = String(ids.length);
      }
    }

    function openTransferAgency(agencyId, agencyName, currentRole, currentStaffId) {
      document.getElementById('transfer_agency_id').value = agencyId;
      document.getElementById('transfer_agency_name').value = agencyName;
      document.getElementById('transfer_current_under').value = `${currentRole || 'unassigned'} (${currentStaffId || 0})`;
      document.getElementById('transfer_target_staff_id').value = '';
      document.getElementById('transfer_target_role').value = 'assistant_manager';
      setTransferScope('single');
      const modal = new bootstrap.Modal(document.getElementById('transferAgencyModal'));
      modal.show();
    }

    function openTransferAllVisible() {
      const ids = getVisibleAgencyIds();
      if (!ids.length) {
        showAlert('No visible agencies to transfer. Adjust filters first.', 'warning');
        return;
      }
      document.getElementById('transfer_agency_id').value = '';
      document.getElementById('transfer_agency_name').value = '';
      document.getElementById('transfer_current_under').value = '';
      document.getElementById('transfer_target_staff_id').value = '';
      document.getElementById('transfer_target_role').value = 'assistant_manager';
      setTransferScope('bulk');
      const modal = new bootstrap.Modal(document.getElementById('transferAgencyModal'));
      modal.show();
    }

    // Edit Agency Form
    document.getElementById('editAgencyForm').addEventListener('submit', async function(e) {
      console.log('editAgencyForm submit event triggered');
      e.preventDefault();
      
      const formData = new FormData(this);
      formData.append('action', 'update');
      
      // Log form data
      for (let [key, value] of formData.entries()) {
        console.log(`Edit FormData: ${key} = ${value}`);
      }
      
      const submitBtn = this.querySelector('button[type="submit"]');
      const originalText = submitBtn.innerHTML;
      console.log('Submit button:', submitBtn);
      
      try {
        submitBtn.innerHTML = '<div class="loading-spinner"></div> Updating...';
        submitBtn.disabled = true;
        console.log('Submit button disabled and loading state set');
        
        console.log('Making fetch request to update agency');
        const response = await fetch(BASE_URL + 'agency_manager.php', {
          method: 'POST',
          body: formData
        });
        console.log('Fetch response received:', response.status);
        
        const result = await response.json();
        console.log('Update response:', result);
        
        if (result.status === 'success') {
          console.log('Agency update successful:', result.message);
          showAlert(`âœ… ${result.message}`, 'success');
          const modal = bootstrap.Modal.getInstance(document.getElementById('editAgencyModal'));
          modal.hide();
          console.log('Modal hidden');
          loadAgencies(); // Refresh agencies list
        } else {
          console.log('Agency update failed:', result.message);
          showAlert(`âŒ ${result.message}`, 'danger');
        }
      } catch (error) {
        console.error('Error updating agency:', error);
        showAlert(`âŒ Error: ${error.message}`, 'danger');
      } finally {
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;
        console.log('Submit button restored');
      }
    });

    document.getElementById('transferAgencyForm').addEventListener('submit', async function(e) {
      e.preventDefault();
      const mode = document.getElementById('transfer_mode').value || 'single';
      const targetRole = document.getElementById('transfer_target_role').value;
      const targetStaffId = document.getElementById('transfer_target_staff_id').value;

      if (mode === 'bulk') {
        const ids = getVisibleAgencyIds();
        if (!ids.length) {
          showAlert('No visible agencies to transfer.', 'warning');
          return;
        }
        if (!confirm(`Transfer ${ids.length} visible agencies under ${targetRole} (${targetStaffId})?`)) {
          return;
        }
        const formData = new FormData();
        formData.append('action', 'transfer_under_bulk');
        formData.append('target_role', targetRole);
        formData.append('target_staff_id', targetStaffId);
        formData.append('agency_ids', ids.join(','));
        try {
          const response = await fetch(BASE_URL + 'agency_manager.php', {
            method: 'POST',
            body: formData
          });
          const result = await response.json();
          if (result.status === 'success') {
            showAlert(result.message, 'success');
            const modal = bootstrap.Modal.getInstance(document.getElementById('transferAgencyModal'));
            if (modal) modal.hide();
            loadAgencies();
          } else {
            showAlert(result.message || 'Bulk transfer failed', 'danger');
          }
        } catch (error) {
          showAlert(`Transfer error: ${error.message}`, 'danger');
        }
        return;
      }

      const formData = new FormData(this);
      formData.append('action', 'transfer_under');
      if (!confirm(`Move this agency under ${targetRole} (${targetStaffId})?`)) {
        return;
      }

      try {
        const response = await fetch(BASE_URL + 'agency_manager.php', {
          method: 'POST',
          body: formData
        });
        const result = await response.json();
        if (result.status === 'success') {
          showAlert(result.message, 'success');
          const modal = bootstrap.Modal.getInstance(document.getElementById('transferAgencyModal'));
          if (modal) modal.hide();
          loadAgencies();
        } else {
          showAlert(result.message || 'Transfer failed', 'danger');
        }
      } catch (error) {
        showAlert(`Transfer error: ${error.message}`, 'danger');
      }
    });

    // Delete Agency
    async function deleteAgency(agencyId, userId) {
      console.log('deleteAgency called:', { agencyId, userId });
      if (!confirm('Are you sure you want to delete this agency? This will also remove all members.')) {
        console.log('Delete cancelled by user');
        return;
      }
      
      try {
        const formData = new FormData();
        formData.append('action', 'delete');
        formData.append('agency_id', agencyId);
        formData.append('user_id', userId);
        
        console.log('Delete FormData:', { action: 'delete', agency_id: agencyId, user_id: userId });
        
        console.log('Making fetch request to delete agency');
        const response = await fetch(BASE_URL + 'agency_manager.php', {
          method: 'POST',
          body: formData
        });
        console.log('Delete response received:', response.status);
        
        const result = await response.json();
        console.log('Delete response JSON:', result);
        
        if (result.status === 'success') {
          console.log('Agency deleted successfully');
          showAlert('âœ… Agency deleted successfully', 'success');
          loadAgencies();
          loadDashboardStats();
        } else {
          console.log('Delete failed:', result.message);
          showAlert(`âŒ ${result.message}`, 'danger');
        }
      } catch (error) {
        console.error('Error deleting agency:', error);
        showAlert(`âŒ Network error: ${error.message}`, 'danger');
      }
    }

    // Add Member Form
    document.getElementById('addMemberForm').addEventListener('submit', async function(e) {
      console.log('addMemberForm submit event triggered');
      e.preventDefault();
      
      const formData = new FormData(this);
      formData.append('action', 'add_member');
      
      // Log form data
      for (let [key, value] of formData.entries()) {
        console.log(`Add Member FormData: ${key} = ${value}`);
      }
      
      const submitBtn = this.querySelector('button[type="submit"]');
      const originalText = submitBtn.innerHTML;
      
      try {
        submitBtn.innerHTML = '<div class="loading-spinner"></div> Adding...';
        submitBtn.disabled = true;
        console.log('Submit button disabled for add member');
        
        console.log('Making fetch request to add member');
        const response = await fetch(BASE_URL + 'agency_manager.php', {
          method: 'POST',
          body: formData
        });
        console.log('Add member response:', response.status);
        
        const result = await response.json();
        console.log('Add member result:', result);
        
        if (result.status === 'success') {
          console.log('Member added successfully:', result.message);
          showAlert(`âœ… ${result.message}`, 'success');
          this.reset();
          console.log('Add member form reset');
        } else {
          console.log('Add member failed:', result.message);
          showAlert(`âŒ ${result.message}`, 'danger');
        }
      } catch (error) {
        console.error('Error adding member:', error);
        showAlert(`âŒ Error: ${error.message}`, 'danger');
      } finally {
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;
        console.log('Add member submit button restored');
      }
    });

    // Remove Member Form
    document.getElementById('removeMemberForm').addEventListener('submit', async function(e) {
      console.log('removeMemberForm submit event triggered');
      e.preventDefault();
      
      const formData = new FormData(this);
      formData.append('action', 'remove_member');
      
      // Log form data
      for (let [key, value] of formData.entries()) {
        console.log(`Remove Member FormData: ${key} = ${value}`);
      }
      
      const submitBtn = this.querySelector('button[type="submit"]');
      const originalText = submitBtn.innerHTML;
      
      try {
        submitBtn.innerHTML = '<div class="loading-spinner"></div> Removing...';
        submitBtn.disabled = true;
        console.log('Submit button disabled for remove member');
        
        console.log('Making fetch request to remove member');
        const response = await fetch(BASE_URL + 'agency_manager.php', {
          method: 'POST',
          body: formData
        });
        console.log('Remove member response:', response.status);
        
        const result = await response.json();
        console.log('Remove member result:', result);
        
        if (result.status === 'success') {
          console.log('Member removed successfully:', result.message);
          showAlert(`âœ… ${result.message}`, 'success');
          this.reset();
          console.log('Remove member form reset');
        } else {
          console.log('Remove member failed:', result.message);
          showAlert(`âŒ ${result.message}`, 'danger');
        }
      } catch (error) {
        console.error('Error removing member:', error);
        showAlert(`âŒ Error: ${error.message}`, 'danger');
      } finally {
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;
        console.log('Remove member submit button restored');
      }
    });

    // View Members Form
    document.getElementById('viewMembersForm').addEventListener('submit', async function(e) {
      console.log('viewMembersForm submit event triggered');
      e.preventDefault();
      
      const formData = new FormData(this);
      formData.append('action', 'get_members');
      
      // Log form data
      for (let [key, value] of formData.entries()) {
        console.log(`View Members FormData: ${key} = ${value}`);
      }
      
      const submitBtn = this.querySelector('button[type="submit"]');
      const originalText = submitBtn.innerHTML;
      const membersList = document.getElementById('membersList');
      
      console.log('Members list element:', membersList);
      
      try {
        submitBtn.innerHTML = '<div class="loading-spinner"></div> Loading...';
        submitBtn.disabled = true;
        membersList.innerHTML = '<div class="text-center py-3"><div class="loading-spinner mx-auto mb-2"></div><p>Loading members...</p></div>';
        console.log('Loading state set for members list');
        
        console.log('Making fetch request to get members');
        const response = await fetch(BASE_URL + 'agency_manager.php', {
          method: 'POST',
          body: formData
        });
        console.log('Get members response:', response.status);
        
        const result = await response.json();
        console.log('Get members result:', result);
        
        if (result.status === 'success') {
          console.log('Number of members:', result.data.members.length);
          if (result.data.members.length === 0) {
            console.log('No members found');
            membersList.innerHTML = `
              <div class="alert alert-info text-center">
                <i class="mdi mdi-information me-2"></i>No members found for this agency.
              </div>
            `;
          } else {
            console.log('Building members HTML...');
            let html = `
              <h5>Agency Members (${result.data.total_members})</h5>
              <div class="member-list">
            `;
            
            result.data.members.forEach(member => {
              console.log('Processing member:', member.username, member.id);
              html += `
                <div class="member-item">
                  <div>
                    <strong>${escapeHtml(member.username)}</strong><br>
                    <small class="text-muted">
                      <i class="mdi mdi-email me-1"></i>${escapeHtml(member.email)} | 
                      <i class="mdi mdi-earth me-1"></i>${member.country || 'N/A'} | 
                      <i class="mdi mdi-calendar me-1"></i>Joined: ${formatDate(member.joined_at)}
                    </small>
                  </div>
                  <div>
                    <small class="text-muted">ID: ${member.id}</small>
                  </div>
                </div>
              `;
            });
            
            html += '</div>';
            membersList.innerHTML = html;
            console.log('Members HTML inserted into DOM');
          }
        } else {
          console.log('Failed to load members:', result.message);
          membersList.innerHTML = `
            <div class="alert alert-danger text-center">
              <i class="mdi mdi-alert me-2"></i>Failed to load members: ${result.message}
            </div>
          `;
        }
      } catch (error) {
        console.error('Error loading members:', error);
        membersList.innerHTML = `
          <div class="alert alert-danger text-center">
            <i class="mdi mdi-alert me-2"></i>Network error: ${error.message}
          </div>
        `;
      } finally {
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;
        console.log('View members submit button restored');
      }
    });

    // Load all users
    async function loadAllUsers() {
      console.log('loadAllUsers called');
      const usersList = document.getElementById('usersList');
      console.log('Users list element:', usersList);
      
      try {
        usersList.innerHTML = `
          <div class="text-center py-4">
            <div class="loading-spinner mx-auto mb-2"></div>
            <p>Loading users...</p>
          </div>
        `;
        console.log('Loading spinner shown for users');
        
        const formData = new FormData();
        formData.append('action', 'get_all_users');
        console.log('FormData prepared for get_all_users');
        
        console.log('Making fetch request to get all users');
        const response = await fetch(BASE_URL + 'agency_manager.php', {
          method: 'POST',
          body: formData
        });
        console.log('Get users response:', response.status);
        
        const result = await response.json();
        console.log('Get users result:', result);
        
        if (result.status === 'success') {
          console.log('Number of users:', result.data.users.length);
          if (result.data.users.length === 0) {
            console.log('No users found');
            usersList.innerHTML = `
              <div class="alert alert-info text-center">
                <i class="mdi mdi-information me-2"></i>No users found.
              </div>
            `;
          } else {
            console.log('Building users table HTML...');
            let html = `
              <div class="table-responsive">
                <table class="table table-hover">
                  <thead>
                    <tr>
                      <th>ID</th>
                      <th>Username</th>
                      <th>Email</th>
                      <th>Country</th>
                      <th>Joined</th>
                      <th>Actions</th>
                    </tr>
                  </thead>
                  <tbody>
            `;
            
            result.data.users.forEach(user => {
              console.log('Processing user:', user.username, user.id);
              html += `
                <tr data-username="${escapeHtml(user.username).toLowerCase()}" data-email="${escapeHtml(user.email).toLowerCase()}">
                  <td>${user.id}</td>
                  <td>${escapeHtml(user.username)}</td>
                  <td>${escapeHtml(user.email)}</td>
                  <td>${user.country || 'N/A'}</td>
                  <td>${formatDate(user.created_at)}</td>
                  <td>
                    <button class="btn btn-sm btn-outline-primary" onclick="viewUserDetails(${user.id})">
                      <i class="mdi mdi-eye"></i> Details
                    </button>
                  </td>
                </tr>
              `;
            });
            
            html += `
                  </tbody>
                </table>
              </div>
            `;
            usersList.innerHTML = html;
            console.log('Users table inserted into DOM');
          }
        } else {
          console.log('Failed to load users:', result.message);
          usersList.innerHTML = `
            <div class="alert alert-danger text-center">
              <i class="mdi mdi-alert me-2"></i>Failed to load users: ${result.message}
            </div>
          `;
        }
      } catch (error) {
        console.error('Error loading users:', error);
        usersList.innerHTML = `
          <div class="alert alert-danger text-center">
            <i class="mdi mdi-alert me-2"></i>Network error: ${error.message}
          </div>
        `;
      }
    }

    // Filter users by search term
    function filterUsers() {
      console.log('filterUsers called');
      const searchTerm = document.getElementById('userSearch').value.toLowerCase();
      const rows = document.querySelectorAll('#usersList tbody tr');
      
      console.log('Search term:', searchTerm);
      console.log('Number of user rows:', rows.length);
      
      rows.forEach(row => {
        const username = row.getAttribute('data-username');
        const email = row.getAttribute('data-email');
        
        console.log(`Checking user: ${username}, email: ${email}`);
        
        if (username.includes(searchTerm) || email.includes(searchTerm)) {
          row.style.display = '';
          console.log('User row shown');
        } else {
          row.style.display = 'none';
          console.log('User row hidden');
        }
      });
    }

    // View user details
    async function viewUserDetails(userId) {
      console.log('viewUserDetails called with user ID:', userId);
      try {
        const formData = new FormData();
        formData.append('action', 'get_user');
        formData.append('user_id', userId);
        console.log('FormData for user details:', { action: 'get_user', user_id: userId });
        
        console.log('Making fetch request for user details');
        const response = await fetch(BASE_URL + 'agency_manager.php', {
          method: 'POST',
          body: formData
        });
        console.log('User details response:', response.status);
        
        const result = await response.json();
        console.log('User details result:', result);
        
        if (result.status === 'success') {
          const user = result.data;
          console.log('User details retrieved:', user);
          const modalContent = document.getElementById('userDetailsContent');
          
          modalContent.innerHTML = `
            <div class="row">
              <div class="col-md-4 text-center">
                <div class="user-avatar mx-auto mb-3" style="width: 80px; height: 80px; font-size: 2rem;">
                  ${user.username.charAt(0).toUpperCase()}
                </div>
                <h5>${escapeHtml(user.username)}</h5>
                <p class="text-muted">User ID: ${user.id}</p>
              </div>
              <div class="col-md-8">
                <div class="row mb-3">
                  <div class="col-6">
                    <strong>Email:</strong><br>
                    ${escapeHtml(user.email)}
                  </div>
                  <div class="col-6">
                    <strong>Country:</strong><br>
                    ${user.country || 'N/A'}
                  </div>
                </div>
                <div class="row mb-3">
                  <div class="col-6">
                    <strong>Gender:</strong><br>
                    ${user.gender || 'N/A'}
                  </div>
                  <div class="col-6">
                    <strong>Joined:</strong><br>
                    ${formatDate(user.created_at)}
                  </div>
                </div>
                <div class="row">
                  <div class="col-12">
                    <strong>Last Active:</strong><br>
                    ${user.last_active ? formatDate(user.last_active) : 'N/A'}
                  </div>
                </div>
              </div>
            </div>
          `;
          
          console.log('User details modal content set');
          const modal = new bootstrap.Modal(document.getElementById('userDetailsModal'));
          modal.show();
          console.log('User details modal shown');
        } else {
          console.log('Failed to get user details:', result.message);
          showAlert(`âŒ ${result.message}`, 'danger');
        }
      } catch (error) {
        console.error('Error getting user details:', error);
        showAlert(`âŒ Error: ${error.message}`, 'danger');
      }
    }

    // View Agency Members from agencies list
    async function viewAgencyMembers(agencyId) {
      console.log('viewAgencyMembers called with agency ID:', agencyId);
      // Switch to members tab
      const membersTab = new bootstrap.Tab(document.getElementById('members-tab'));
      membersTab.show();
      console.log('Switched to members tab');
      
      // Set agency ID and trigger form submission
      document.querySelector('#viewMembersForm input[name="agency_id"]').value = agencyId;
      console.log('Set agency ID in form:', agencyId);
      document.getElementById('viewMembersForm').dispatchEvent(new Event('submit'));
      console.log('Triggered view members form submission');
    }

    // Clear create form
    function clearCreateForm() {
      document.getElementById('createAgencyForm').reset();
      const tbody = document.getElementById('bulkAgencyRows');
      if (tbody) {
        tbody.innerHTML = '';
        for (let i = 0; i < 5; i++) addBulkAgencyRow();
      }
    }

    // Initialize
    document.addEventListener('DOMContentLoaded', function() {
      console.log('DOMContentLoaded event fired');
      const canCreate = !(window.ADMIN_ROLE_FLAGS) || window.ADMIN_ROLE_FLAGS.canCreateAgency !== false;
      if (!canCreate) {
        document.querySelectorAll('#create-tab, [onclick*="create-tab"]').forEach(el => el.style.display = 'none');
        const createPane = document.getElementById('create');
        if (createPane) createPane.classList.remove('show', 'active');
        const manageTab = document.getElementById('manage-tab');
        const managePane = document.getElementById('manage');
        if (manageTab && managePane) {
          manageTab.classList.add('active');
          managePane.classList.add('show', 'active');
        }
      }
      console.log('Initializing dashboard...');
      loadPendingApprovals();
      loadAgencies();
      loadDashboardStats();
      console.log('Initialization complete');
    });
  </script>

<?php foot(); ?>
