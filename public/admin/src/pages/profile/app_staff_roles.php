<?php
/**
 * App Administrator — Flutter Center roles, assigned users, Super Admin overview + PDF.
 */
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../user_role_helper.php';
require_once __DIR__ . '/../../../../flutter_staff_helper.php';

head();

if (!check_access('app_administrator')) {
    echo '<div class="alert alert-danger"><i class="mdi mdi-lock"></i> Permission denied.</div>';
    foot();
    exit;
}

user_role_ensure_schema($conn);
user_role_seed_default_pngs($conn);
flutter_staff_seed_roles($conn);

foreach (['Manager', 'Super Admin', 'Admin', 'Assistant Manager', 'BD'] as $rname) {
    $st = $conn->prepare('SELECT id FROM roles WHERE name = ? LIMIT 1');
    $st->bind_param('s', $rname);
    $st->execute();
    $ex = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$ex) {
        $ins = $conn->prepare('INSERT INTO roles (name) VALUES (?)');
        $ins->bind_param('s', $rname);
        $ins->execute();
        $ins->close();
    }
}

$apiBase = rtrim((string) (defined('APP_BASE_URL') ? APP_BASE_URL : ''), '/');
if ($apiBase === '') {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $apiBase = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'swanstarvoice.online');
}
$adminSessionId = (int) ($_SESSION['user_id'] ?? 0);
?>

<style>
.app-admin-wrap .role-select-bar {
  background: #fff;
  border: 1px solid #e5e7eb;
  border-radius: 10px;
  padding: 1rem 1.25rem;
  margin-bottom: 1.25rem;
}
.app-admin-wrap .role-meta {
  display: flex;
  align-items: center;
  gap: 1rem;
  flex-wrap: wrap;
  margin-top: .75rem;
  padding-top: .75rem;
  border-top: 1px solid #f0f0f0;
}
.app-admin-wrap .role-meta img {
  width: 48px; height: 48px; object-fit: contain; border-radius: 8px; background: #f8f9fa;
}
.app-admin-wrap .stat-pill {
  display: inline-block;
  background: #f3f4f6;
  border-radius: 999px;
  padding: .25rem .75rem;
  font-size: .85rem;
  color: #374151;
}
.app-admin-wrap .avatar-sm {
  width: 36px; height: 36px; border-radius: 50%; object-fit: cover; background: #eee;
}
.app-admin-wrap .role-badge {
  display: inline-block;
  background: #eef2ff;
  color: #3730a3;
  border-radius: 6px;
  padding: 2px 8px;
  font-size: 12px;
  margin: 1px 2px;
}
.app-admin-wrap .user-tag {
  display: inline-block;
  background: #fff7ed;
  color: #9a3412;
  border: 1px solid #fed7aa;
  border-radius: 6px;
  padding: 2px 8px;
  font-size: 11px;
  margin: 1px 2px;
}
.app-admin-wrap .table td { vertical-align: middle; }
.app-admin-wrap pre.json-box {
  background: #0f172a;
  color: #e2e8f0;
  border-radius: 8px;
  padding: 1rem;
  font-size: 12px;
  max-height: 420px;
  overflow: auto;
  margin: 0;
}
.app-admin-wrap .section-card {
  border: 1px solid #e5e7eb;
  border-radius: 10px;
  background: #fff;
  margin-bottom: 1.25rem;
}
.app-admin-wrap .section-card .card-body { padding: 1.25rem; }
.perm-list { margin: 0; padding-left: 1.1rem; }
.perm-list li { margin-bottom: .35rem; }
.app-admin-wrap .ov-card {
  border: 1px solid #e5e7eb;
  border-radius: 10px;
  padding: 1rem 1.1rem;
  background: #f8fafc;
  height: 100%;
}
.app-admin-wrap .ov-card .ov-label { font-size: 12px; color: #64748b; text-transform: uppercase; letter-spacing: .03em; }
.app-admin-wrap .ov-card .ov-num { font-size: 1.6rem; font-weight: 700; color: #0f172a; line-height: 1.2; }
.app-admin-wrap tr.staff-row { cursor: pointer; }
.app-admin-wrap tr.staff-row:hover { background: #f1f5f9; }
.app-admin-wrap .role-cards { display: flex; flex-wrap: wrap; gap: .75rem; margin-bottom: 1rem; }
.app-admin-wrap .role-card {
  flex: 1 1 160px;
  min-width: 140px;
  border: 2px solid #e5e7eb;
  border-radius: 12px;
  padding: .9rem 1rem;
  background: #fff;
  cursor: pointer;
  text-align: left;
}
.app-admin-wrap .role-card:hover { border-color: #93c5fd; background: #f8fbff; }
.app-admin-wrap .role-card.active { border-color: #2563eb; background: #eff6ff; box-shadow: 0 0 0 3px rgba(37,99,235,.15); }
.app-admin-wrap .role-card .rc-name { font-weight: 700; font-size: 1rem; }
.app-admin-wrap .role-card .rc-count { font-size: 12px; color: #64748b; }
#pdfReportContainer {
  position: absolute;
  left: -9999px;
  top: 0;
  width: 794px;
  background: #fff !important;
  color: #111 !important;
  opacity: 1 !important;
  visibility: visible !important;
  pointer-events: none;
}
</style>

<div class="app-admin-wrap">
  <div class="row">
    <div class="col-12 d-flex justify-content-between align-items-start flex-wrap mb-3">
      <div>
        <h2 class="mb-1"><i class="mdi mdi-account-star menu-icon"></i> App Administrator</h2>
        <p class="text-muted mb-0">Select a country to see Manager, Super Admin, Admin, Assistant Manager, BD, and agencies for that country. Diamond work is the current month only (all countries). An Assistant Manager row PDF shows only that Assistant Manager's work.</p>
      </div>
      <div class="mt-2">
        <button type="button" class="btn btn-danger btn-lg" id="btnRolePdfTop">Download PDF</button>
      </div>
    </div>
  </div>

  <div class="role-cards" id="roleCards"></div>

  <!-- Role filter -->
  <div class="role-select-bar">
    <div class="form-row align-items-end">
      <div class="form-group col-md-3 mb-md-0">
        <label class="font-weight-bold">Select role</label>
        <select class="form-control form-control-lg" id="roleSelect">
          <option value="">Loading…</option>
        </select>
      </div>
      <div class="form-group col-md-3 mb-md-0">
        <label class="font-weight-bold">Country</label>
        <select class="form-control form-control-lg" id="countrySelect">
          <option value="">All countries</option>
        </select>
      </div>
      <div class="form-group col-md-3 mb-md-0">
        <label>Filter assigned users</label>
        <input type="text" class="form-control" id="assignedSearch" placeholder="id / unique / name">
      </div>
      <div class="form-group col-md-3 mb-0">
        <button type="button" class="btn btn-primary mr-2" id="btnLoadAssigned">Load users</button>
        <button type="button" class="btn btn-danger mr-2" id="btnRolePdf">Download PDF</button>
        <button type="button" class="btn btn-outline-secondary mr-2" id="btnPerms">Permissions</button>
        <button type="button" class="btn btn-outline-danger mt-2" id="btnResetCountry" disabled>Reset Country Roles</button>
      </div>
    </div>
    <div class="row mt-3" id="roleStatsRow" style="display:none;">
      <div class="col-md-2 mb-2"><div class="ov-card"><div class="ov-label">Manager</div><div class="ov-num" id="stManager">0</div></div></div>
      <div class="col-md-2 mb-2"><div class="ov-card"><div class="ov-label">Super Admin</div><div class="ov-num" id="stSa">0</div></div></div>
      <div class="col-md-2 mb-2"><div class="ov-card"><div class="ov-label">Admin</div><div class="ov-num" id="stAdmin">0</div></div></div>
      <div class="col-md-2 mb-2"><div class="ov-card"><div class="ov-label">Assistant Manager</div><div class="ov-num" id="stAm">0</div></div></div>
      <div class="col-md-2 mb-2"><div class="ov-card"><div class="ov-label">BD</div><div class="ov-num" id="stBd">0</div></div></div>
      <div class="col-md-2 mb-2"><div class="ov-card"><div class="ov-label">Total agencies</div><div class="ov-num" id="stAgencies">0</div></div></div>
      <div class="col-md-2 mb-2"><div class="ov-card"><div class="ov-label">This month diamonds</div><div class="ov-num" id="stDiamonds">0</div><small class="text-muted" id="stDiamondPeriod"></small></div></div>
    </div>
    <div id="roleBreakdown" class="mt-3"></div>
    <div class="role-meta" id="roleMeta" style="display:none;">
      <img id="roleMetaImg" src="" alt="">
      <div>
        <div class="font-weight-bold" id="roleMetaName">—</div>
        <div class="text-muted small">role_id: <span id="roleMetaId">—</span></div>
      </div>
      <span class="stat-pill"><strong id="roleMetaCount">0</strong> assigned</span>
      <span class="stat-pill text-truncate" style="max-width:280px" id="roleMetaPng">png: —</span>
    </div>
  </div>

  <!-- Assigned users -->
  <div class="section-card">
    <div class="card-body">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="card-title mb-0">Assigned users <span class="badge badge-primary" id="assignedCountBadge">0</span></h4>
        <small class="text-muted">Country PDF = the full country. Assistant Manager row PDF = that Assistant Manager's history only.</small>
      </div>
      <div class="table-responsive">
        <table class="table table-hover table-sm mb-0">
          <thead class="thead-light">
            <tr>
              <th></th>
              <th>user_id</th>
              <th>unique_user_id</th>
              <th>tags</th>
              <th>username / name</th>
              <th>country</th>
              <th>staff under</th>
              <th>agencies</th>
              <th>this month</th>
              <th>role_name</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody id="assignedTable">
            <tr><td colspan="11" class="text-center text-muted py-4">Click Manager, Super Admin, Admin, Assistant Manager, or BD above</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Assign new -->
  <div class="section-card">
    <div class="card-body">
      <h4 class="card-title">Assign role to app user</h4>
      <div class="form-row align-items-end">
        <div class="form-group col-md-3">
          <label>Role</label>
          <select class="form-control" id="assignRoleSelect"></select>
        </div>
        <div class="form-group col-md-4">
          <label>Search user</label>
          <input type="text" class="form-control" id="userSearch" placeholder="e.g. 90086480">
        </div>
        <div class="form-group col-md-2">
          <button class="btn btn-primary btn-block" type="button" onclick="searchUsers()">Search</button>
        </div>
      </div>
      <div class="table-responsive">
        <table class="table table-sm table-hover">
          <thead class="thead-light">
            <tr>
              <th>user_id</th>
              <th>unique</th>
              <th>username</th>
              <th>country</th>
              <th>role_name</th>
              <th>roles[]</th>
              <th></th>
            </tr>
          </thead>
          <tbody id="usersTable">
            <tr><td colspan="7" class="text-muted text-center">Search to find a user</td></tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Assign a role under this staff row (no coins) -->
<div class="modal fade" id="staffUnderModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Assign role under this staff</h5>
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
      </div>
      <div class="modal-body">
        <p class="text-muted small mb-3">Is row ke under role jayegi — coins nahi. User isi staff ke assigned_by tree me aayega.</p>
        <input type="hidden" id="suStaffId" value="0">
        <div class="form-group">
          <label>Staff (this row)</label>
          <input type="text" class="form-control" id="suStaffLabel" readonly>
        </div>
        <div class="form-group">
          <label>User to place under them</label>
          <input type="text" class="form-control" id="suTargetId" placeholder="users.id or unique ID">
        </div>
        <div class="form-group mb-0">
          <label>Role under this staff</label>
          <select class="form-control" id="suRoleKey"></select>
        </div>
        <div id="suResult" class="mt-3" style="display:none;"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
        <button type="button" class="btn btn-primary" id="suSaveBtn" onclick="saveAssignUnder()">Assign under</button>
      </div>
    </div>
  </div>
</div>

<!-- Change Unique ID modal -->
<div class="modal fade" id="uidModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Change Unique ID</h5>
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
      </div>
      <div class="modal-body">
        <p class="text-muted mb-2">English letters and numbers only, <strong>1 to 12 characters</strong>. IDs like <code>king</code>, <code>10</code>, and <code>king10</code> are allowed, but already assigned IDs cannot be reused.</p>
        <div class="form-group">
          <label>User ID</label>
          <input type="text" class="form-control" id="uidTargetId" readonly>
        </div>
        <div class="form-group">
          <label>Current Unique ID</label>
          <input type="text" class="form-control" id="uidCurrent" readonly>
        </div>
        <div class="form-group mb-0">
          <label>New Unique ID</label>
          <input type="text" class="form-control" id="uidNew" minlength="1" maxlength="12" inputmode="text" pattern="[A-Za-z0-9]+" placeholder="1 to 12 characters, e.g. king144">
          <small class="text-muted">English letters and numbers only; maximum 12 characters.</small>
        </div>
        <div id="uidResult" class="mt-3" style="display:none;"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
        <button type="button" class="btn btn-success" id="uidSaveBtn" onclick="saveUniqueId()">Save</button>
      </div>
    </div>
  </div>
</div>

<!-- Tags modal -->
<div class="modal fade" id="tagsModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">User Tags <small class="text-muted" id="tagsModalUser"></small></h5>
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
      </div>
      <div class="modal-body">
        <p class="text-muted">These are the same tags used by the app API <code>get_user_tags.php</code> / profile.</p>
        <div id="tagsCatalog" class="row"></div>
        <div class="form-group mt-3 mb-0">
          <label>Custom tag</label>
          <input type="text" class="form-control" id="tagsCustom" maxlength="50" placeholder="type name and Save">
        </div>
        <div class="form-group mt-2 mb-0">
          <label>Tag image (optional)</label>
          <input type="file" class="form-control" id="tagsImage" accept="image/png,image/jpeg,image/jpg,image/gif,image/webp">
        </div>
        <div id="tagsResult" class="mt-3" style="display:none;"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
        <button type="button" class="btn btn-primary" id="tagsSaveBtn" onclick="saveUserTags()">Save Tags</button>
      </div>
    </div>
  </div>
</div>

<!-- Permissions modal -->
<div class="modal fade" id="permModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="permModalTitle">Permissions</h5>
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
      </div>
      <div class="modal-body" id="permModalBody"></div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<!-- Super Admin / staff country overview -->
<div class="modal fade" id="overviewModal" tabindex="-1">
  <div class="modal-dialog modal-xl">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="overviewTitle">Staff overview</h5>
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
      </div>
      <div class="modal-body" id="overviewBody">
        <div class="text-muted">Loading…</div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-danger" id="overviewPdfBtn" disabled>
          <i class="mdi mdi-file-pdf"></i> Download PDF
        </button>
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
<div id="pdfReportContainer"></div>

<!-- API JSON modal -->
<div class="modal fade" id="jsonModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">API preview — user roles payload</h5>
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
      </div>
      <div class="modal-body">
        <pre class="json-box" id="jsonBox"></pre>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<!-- Reset country staff roles confirmation modal -->
<div class="modal fade" id="resetCountryModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Reset Country Roles</h5>
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
      </div>
      <div class="modal-body">
        <p class="mb-2">Are you sure you want to remove all App Staff roles (<strong>Manager, Super Admin, Admin, Assistant Manager, BD</strong>) for <strong id="resetCountryName"></strong>?</p>
        <p class="text-muted small mb-0">Users in other countries, Coin Seller roles, and Agency records will not be affected.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">No</button>
        <button type="button" class="btn btn-danger" id="btnConfirmResetCountry">Yes, Reset Roles</button>
      </div>
    </div>
  </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<script>
(function() {
  var API = <?php echo json_encode($apiBase . '/role_api.php'); ?>;
  var PAGE_DIR = <?php echo json_encode(rtrim(BASE_URL, '/') . '/pages/profile/'); ?>;
  var OVERVIEW_API = PAGE_DIR + 'app_staff_overview_api.php';
  var OVERVIEW_PRINT = PAGE_DIR + 'app_staff_overview_print.php';
  var CHANGE_UID_API = <?php echo json_encode($apiBase . '/Admin_Change_User_ID_API.php'); ?>;
  var TAGS_GET = <?php echo json_encode($apiBase . '/admin_get_user_tags.php'); ?>;
  var TAGS_ADD = <?php echo json_encode($apiBase . '/admin_add_user_tags.php'); ?>;
  var TAGS_REMOVE = <?php echo json_encode($apiBase . '/admin_remove_user_tags.php'); ?>;
  var ADMIN_ID = <?php echo (int) $adminSessionId; ?>;
  var STAFF_NAMES = ['Manager', 'Super Admin', 'Admin', 'Assistant Manager', 'BD'];
  var UNDER_ROLES = {
    'Manager': [
      { key: 'assistant_manager', label: 'Assistant Manager' },
      { key: 'super_admin', label: 'Super Admin' },
      { key: 'admin', label: 'Admin' },
      { key: 'bd', label: 'BD' }
    ],
    'Assistant Manager': [
      { key: 'super_admin', label: 'Super Admin' },
      { key: 'admin', label: 'Admin' },
      { key: 'bd', label: 'BD' }
    ],
    'Super Admin': [
      { key: 'admin', label: 'Admin' },
      { key: 'bd', label: 'BD' }
    ],
    'Admin': [
      { key: 'bd', label: 'BD' }
    ],
    'BD': []
  };
  function underRolesFor(name) {
    return UNDER_ROLES[name] || [];
  }
  var TAG_CATALOG = [
    ['super_admin','Super Admin'],['admin','Admin'],['bd_admin','BD Admin'],['bd','BD'],
    ['app_owner','App Owner'],['app_developer','App Developer'],
    ['agency_owner','Agency Owner'],['super_agency','Super Agency'],['manager','Manager'],
    ['pakistan_manager','Pakistan Manager'],['india_manager','India Manager'],['gulf_manager','Gulf Manager'],
    ['pakistan_country_head','Pakistan Country Head'],['gulf_country','Gulf Country'],
    ['official_host','Official Host'],['senior_host','Senior Host'],['super_host','Super Host'],
    ['star_owner','Star Owner'],['official_cs','Official CS'],['global_official','Global Official'],
    ['coin_seller','Coin Seller'],['official_coin_seller','Official Coin Seller'],
    ['rich_man','Rich Man'],['rich_women','Rich Women'],['super_idol','Super Idol'],
    ['top_monthly_room','Top Monthly Room'],['ban_management','Ban Management'],
    ['super_recharge_user','Super Recharge User'],['imran','Imran'],['mr_dark','Mr. Dark'],
    ['top1_gamer','Top 1 Gamer'],['top2_gamer','Top 2 Gamer'],
    ['cp_top1','CP Top 1'],['cp_top2','CP Top 2'],
    ['top1_agency_owner','Top 1 Agency Owner'],['top2_agency_owner','Top 2 Agency Owner']
  ];
  var currentTagRows = [];
  var currentTagUserId = 0;
  var staffRoles = [];
  var selectedRoleId = 0;
  var lastAssignedUsers = [];

  function selectedCountry() {
    var el = document.getElementById('countrySelect');
    return el ? String(el.value || '').trim() : '';
  }
  function countryQuery(prefix) {
    var c = selectedCountry();
    if (!c) return '';
    return (prefix || '&') + 'country=' + encodeURIComponent(c);
  }

  var ROLE_PERMS = {
    'Manager': {
      allowed: [
        'Unique ID change',
        'Country transfer',
        'Mall send / Send VIP',
        'Agency create',
        'Agency view + this month diamonds (all staff-created agencies in the country)',
        'Staff list: every Assistant Manager, Super Admin, Admin, and BD in the country, with each person’s work',
        'Country work totals on Manager Center',
        'Create Assistant Manager, Super Admin, Admin, BD (same country only)',
        'Flutter Manager Center'
      ],
      blocked: [
        'Create another Manager from app',
        'Other country access'
      ]
    },
    'Super Admin': {
      allowed: [
        'Agency create',
        'Agency view + this month diamonds (agencies this person created only)',
        'Unique ID change',
        'Staff create (Admin only, same country)',
        'SA dashboard / country tools',
        'Flutter Super Admin Center (WhatsApp / salary / BD invite)'
      ],
      blocked: [
        'User gmail / email show',
        'User delete',
        'Other country access'
      ]
    },
    'Admin': {
      allowed: [
        'Agency create',
        'Agency view + this month diamonds (agencies this person created only)',
        'Unique ID change',
        'Create BD (same country only)',
        'Flutter Admin Center'
      ],
      blocked: [
        'User delete',
        'Mall send (AM tool)',
        'Country transfer (AM tool)'
      ]
    },
    'Assistant Manager': {
      allowed: [
        'Unique ID change',
        'User delete (account deletion approve)',
        'Country flag change',
        'Mall send',
        'Agency create',
        'Agency view + this month diamonds (agencies this person created only)',
        'Create Admin, BD, and Super Admin (same country only)',
        'Flutter Assistant Manager Center'
      ],
      blocked: [
        'Other country access'
      ]
    },
    'BD': {
      allowed: [
        'Agency create',
        'Agency view + this month diamonds (agencies this person created only)',
        'Total agencies'
      ],
      blocked: [
        'Unique ID change',
        'User delete',
        'Mall send',
        'Staff create'
      ]
    }
  };
  var lastOverview = null;
  var lastRoleOverview = null;
  var peopleStats = {};

  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;')
      .replace(/"/g,'&quot;');
  }

  function showModal(id) {
    if (window.jQuery) jQuery('#' + id).modal('show');
    else document.getElementById(id).style.display = 'block';
  }

  function selectedRole() {
    for (var i = 0; i < staffRoles.length; i++) {
      if (String(staffRoles[i].id) === String(selectedRoleId)) return staffRoles[i];
    }
    return null;
  }

  function openUserPdf(uid) {
    if (!uid) return;
    var url = OVERVIEW_PRINT + '?user_id=' + encodeURIComponent(uid) + countryQuery('&');
    var w = window.open(url, '_blank');
    if (!w) window.location.href = url;
  }
  window.openUserPdf = openUserPdf;

  function downloadCreatorsOnlyPdf() {
    var c = selectedCountry();
    var rid = selectedRoleId || (document.getElementById('roleSelect') ? document.getElementById('roleSelect').value : '');
    var url = OVERVIEW_PRINT + '?view=creators';
    if (c) {
      url += '&country=' + encodeURIComponent(c);
      if (rid) url += '&role_id=' + encodeURIComponent(rid);
    } else if (rid) {
      url += '&role_id=' + encodeURIComponent(rid);
    } else {
      url += '&country=all';
    }
    var w = window.open(url, '_blank');
    if (!w || w.closed || typeof w.closed === 'undefined') {
      window.location.href = url;
    }
  }

  function downloadHarAgencyOnlyPdf() {
    var c = selectedCountry();
    var rid = selectedRoleId || (document.getElementById('roleSelect') ? document.getElementById('roleSelect').value : '');
    var url = OVERVIEW_PRINT + '?view=agencies';
    if (c) {
      url += '&country=' + encodeURIComponent(c);
      if (rid) url += '&role_id=' + encodeURIComponent(rid);
    } else if (rid) {
      url += '&role_id=' + encodeURIComponent(rid);
    } else {
      url += '&country=all';
    }
    var w = window.open(url, '_blank');
    if (!w || w.closed || typeof w.closed === 'undefined') {
      window.location.href = url;
    }
  }

  function downloadAgenciesStaffPdf() {
    downloadCreatorsOnlyPdf();
  }

  function openRolePdf(agenciesOnly) {
    if (agenciesOnly === true) {
      downloadCreatorsOnlyPdf();
      return;
    }
    var c = selectedCountry();
    var rid = selectedRoleId || (document.getElementById('roleSelect') ? document.getElementById('roleSelect').value : '');
    var url;
    if (c) {
      url = OVERVIEW_PRINT + '?country=' + encodeURIComponent(c);
      if (rid) url += '&role_id=' + encodeURIComponent(rid);
    } else if (rid) {
      url = OVERVIEW_PRINT + '?role_id=' + encodeURIComponent(rid);
    } else {
      url = OVERVIEW_PRINT + '?country=all';
    }
    var w = window.open(url, '_blank');
    if (!w || w.closed || typeof w.closed === 'undefined') {
      window.location.href = url;
    }
  }

  window.openRolePdf = openRolePdf;
  window.downloadCreatorsOnlyPdf = downloadCreatorsOnlyPdf;
  window.downloadHarAgencyOnlyPdf = downloadHarAgencyOnlyPdf;
  window.downloadAgenciesStaffPdf = downloadAgenciesStaffPdf;

  function fillRoleCards() {
    var box = document.getElementById('roleCards');
    if (!box) return;
    box.innerHTML = staffRoles.map(function(r) {
      var on = String(r.id) === String(selectedRoleId) ? ' active' : '';
      return '<button type="button" class="role-card'+on+'" data-role-id="'+r.id+'">' +
        '<div class="rc-name">'+esc(r.name)+'</div>' +
        '<div class="rc-count">'+(r.assigned_users||0)+' users — click for data + PDF</div>' +
        '</button>';
    }).join('');
    box.querySelectorAll('.role-card').forEach(function(btn) {
      btn.addEventListener('click', function() {
        selectedRoleId = this.getAttribute('data-role-id');
        document.getElementById('roleSelect').value = selectedRoleId;
        document.getElementById('assignRoleSelect').value = selectedRoleId;
        fillRoleCards();
        loadAssigned();
      });
    });
  }

  function fillRoleSelects() {
    var opts = staffRoles.map(function(r) {
      return '<option value="'+r.id+'">'+esc(r.name)+' (#'+r.id+' · '+(r.assigned_users||0)+' users)</option>';
    }).join('');
    document.getElementById('roleSelect').innerHTML = opts || '<option value="">No roles</option>';
    document.getElementById('assignRoleSelect').innerHTML = opts;
    if (staffRoles.length) {
      selectedRoleId = staffRoles[0].id;
      document.getElementById('roleSelect').value = selectedRoleId;
      document.getElementById('assignRoleSelect').value = selectedRoleId;
      updateRoleMeta(staffRoles[0], staffRoles[0].assigned_users || 0);
      fillRoleCards();
      loadAssigned();
    }
  }

  function updateRoleMeta(role, count) {
    if (!role) {
      document.getElementById('roleMeta').style.display = 'none';
      return;
    }
    var img = role.role_image_url || role.role_png || '';
    document.getElementById('roleMeta').style.display = 'flex';
    document.getElementById('roleMetaImg').src = img || '';
    document.getElementById('roleMetaImg').style.display = img ? 'block' : 'none';
    document.getElementById('roleMetaName').textContent = role.name || '—';
    document.getElementById('roleMetaId').textContent = role.id;
    document.getElementById('roleMetaCount').textContent = count != null ? count : (role.assigned_users || 0);
    document.getElementById('roleMetaPng').textContent = 'role_image_url: ' + (img || 'null');
  }

  function tagsChips(tags) {
    if (!tags || !tags.length) return '<span class="text-muted">[]</span>';
    return tags.map(function(t) {
      return '<span class="user-tag">'+esc(t)+'</span>';
    }).join('');
  }

  function rolesChips(roles, uid) {
    if (!roles || !roles.length) return '<span class="text-muted">[]</span>';
    return roles.map(function(r) {
      var rid = r.id || r.role_id || 0;
      var name = esc(r.role_name || r.name);
      if (uid && rid) {
        return '<span class="role-badge">'+name+' <a href="#" title="Remove this role" onclick="unassignOne('+uid+','+rid+');return false;">&times;</a></span>';
      }
      return '<span class="role-badge">'+name+'</span>';
    }).join('');
  }

  function loadRoles() {
    return fetch(API + '?action=list').then(function(r){ return r.json(); }).then(function(d) {
      var all = d.roles || [];
      staffRoles = all.filter(function(r) { return STAFF_NAMES.indexOf(r.name) !== -1; });
      staffRoles.sort(function(a,b) {
        return STAFF_NAMES.indexOf(a.name) - STAFF_NAMES.indexOf(b.name);
      });
      fillRoleSelects();
    });
  }

  function parseJsonResponse(r) {
    return r.text().then(function(t) {
      try { return JSON.parse(t); }
      catch (e) {
        return { status: 'error', message: (t || '').replace(/<[^>]+>/g, ' ').slice(0, 180) || 'Invalid JSON' };
      }
    });
  }

  function applyRoleStats(d) {
    lastRoleOverview = d;
    var t = (d && d.totals) || {};
    var sc = d.staff_counts || {};
    document.getElementById('roleStatsRow').style.display = 'flex';
    document.getElementById('stManager').textContent = fmtNum(t.manager != null ? t.manager : sc.manager);
    document.getElementById('stSa').textContent = fmtNum(t.super_admin != null ? t.super_admin : sc.super_admin);
    document.getElementById('stAdmin').textContent = fmtNum(t.admin != null ? t.admin : sc.admin);
    document.getElementById('stAm').textContent = fmtNum(t.assistant_manager != null ? t.assistant_manager : sc.assistant_manager);
    document.getElementById('stBd').textContent = fmtNum(t.bd != null ? t.bd : sc.bd);
    document.getElementById('stAgencies').textContent = fmtNum(t.agency_count);
    document.getElementById('stDiamonds').textContent = fmtNum(t.total_diamonds);
    var periodEl = document.getElementById('stDiamondPeriod');
    if (periodEl) periodEl.textContent = d.period_label || '';
    document.getElementById('btnRolePdf').disabled = false;
    peopleStats = {};
    (d.people || []).forEach(function(p) { peopleStats[p.id] = p; });
    var box = document.getElementById('roleBreakdown');
    if (!box) return;
    var lists = d.staff_lists || {};
    var html = '';
    if (d.country) html += '<p class="text-muted mb-2">Country: <strong>'+esc(d.country)+'</strong></p>';
    if (lists.manager || lists.super_admin || lists.admin || lists.assistant_manager || lists.bd) {
      html += '<h5 class="mt-2">1) Manager</h5>' + peopleTable(lists.manager);
      html += '<h5 class="mt-3">2) Super Admin</h5>' + peopleTable(lists.super_admin);
      html += '<h5 class="mt-3">3) Admin</h5>' + peopleTable(lists.admin);
      html += '<h5 class="mt-3">4) Assistant Manager</h5>' + peopleTable(lists.assistant_manager);
      html += '<h5 class="mt-3">5) BD</h5>' + peopleTable(lists.bd);
    }
    html += '<div class="d-flex justify-content-between align-items-center mt-3 mb-2 flex-wrap">';
    html += '<h5 class="mb-0">Agencies created by staff' + (d.country ? ' (' + esc(d.country) + ')' : '') + '</h5>';
    html += '<div>';
    html += '<button type="button" class="btn btn-sm btn-danger mr-2" onclick="downloadCreatorsOnlyPdf()"><i class="fa fa-download mr-1"></i>Download PDF (Staff Creators Only)</button>';
    html += '</div>';
    html += '</div>';
    html += '<div class="table-responsive"><table class="table table-sm table-bordered"><thead class="thead-light"><tr><th>Name</th><th>Role</th><th>Agencies created</th><th>This month</th></tr></thead><tbody>';
    (d.creators || []).forEach(function(c) {
      html += '<tr><td>'+esc(c.name)+'</td><td>'+esc(c.role)+'</td><td>'+fmtNum(c.agency_count)+'</td><td>'+fmtNum(c.total_diamonds)+'</td></tr>';
    });
    if (!(d.creators || []).length) html += '<tr><td colspan="4" class="text-muted">No creator records</td></tr>';
    html += '</tbody></table></div>';
    html += '<div class="d-flex justify-content-between align-items-center mt-4 mb-2 flex-wrap">';
    html += '<h5 class="mb-0">Har agency + this month diamonds' + (d.period_label ? ' · ' + esc(d.period_label) : '') + (d.country ? ' (' + esc(d.country) + ')' : '') + '</h5>';
    html += '<div>';
    html += '<button type="button" class="btn btn-sm btn-danger mr-2" onclick="downloadHarAgencyOnlyPdf()"><i class="fa fa-download mr-1"></i>Download PDF (Agencies List Only)</button>';
    html += '<button type="button" class="btn btn-sm btn-outline-danger" onclick="openRolePdf(false)"><i class="fa fa-file-pdf mr-1"></i>Download Full PDF</button>';
    html += '</div>';
    html += '</div>';
    html += '<div class="table-responsive" style="max-height:360px;overflow:auto"><table class="table table-sm table-bordered"><thead class="thead-light"><tr><th>Agency</th><th>Created by</th><th>Role</th><th>Country</th><th>This month</th></tr></thead><tbody>';
    (d.agencies || []).forEach(function(a) {
      html += '<tr><td>'+esc(a.agency_name)+'</td><td>'+esc(a.created_by_name||a.owner_username||'-')+'</td><td>'+esc(a.created_by_role||'')+'</td><td>'+esc(a.country||'')+'</td><td>'+fmtNum(a.total_diamond_coins)+'</td></tr>';
    });
    if (!(d.agencies || []).length) html += '<tr><td colspan="5" class="text-muted">No agencies</td></tr>';
    html += '</tbody></table></div>';
    box.innerHTML = html;
  }

  function loadRoleOverview() {
    var c = selectedCountry();
    if (!selectedRoleId && !c) return Promise.resolve();
    var btn = document.getElementById('btnRolePdf');
    if (btn) btn.disabled = false;
    var url = OVERVIEW_API + '?';
    if (selectedRoleId) {
      url += 'role_id=' + encodeURIComponent(selectedRoleId) + countryQuery('&');
    } else {
      url += 'country=' + encodeURIComponent(c);
    }
    return fetch(url, { credentials: 'same-origin' })
      .then(parseJsonResponse)
      .then(function(d) {
        if (d.status === 'error') {
          lastRoleOverview = null;
          document.getElementById('roleStatsRow').style.display = 'none';
          var box = document.getElementById('roleBreakdown');
          if (box) box.innerHTML = '<div class="text-danger">'+esc(d.message)+'</div>';
          return d;
        }
        applyRoleStats(d);
        return d;
      });
  }

  function loadAssigned() {
    selectedRoleId = document.getElementById('roleSelect').value;
    var c = selectedCountry();
    if (!selectedRoleId && !c) return;
    if (selectedRoleId) {
      fillRoleCards();
      var q = document.getElementById('assignedSearch').value.trim();
      var url = API + '?action=role_users&role_id=' + encodeURIComponent(selectedRoleId);
      if (q) url += '&search=' + encodeURIComponent(q);
      document.getElementById('assignedTable').innerHTML = '<tr><td colspan="11" class="text-center text-muted py-4">Loading…</td></tr>';
      Promise.all([
        fetch(url).then(parseJsonResponse),
        loadRoleOverview().catch(function(e) { return { status: 'error', message: String(e.message || e) }; })
      ]).then(function(parts) {
      var d = parts[0];
      if (d.status === 'error') {
        document.getElementById('assignedTable').innerHTML = '<tr><td colspan="11" class="text-danger text-center">'+esc(d.message)+'</td></tr>';
        return;
      }
      var role = d.role || selectedRole();
      var users = d.users || [];
      var ctry = selectedCountry().toLowerCase();
      if (ctry) {
        users = users.filter(function(u) {
          return String(u.country || '').trim().toLowerCase() === ctry;
        });
      }
      lastAssignedUsers = users;
      updateRoleMeta(role, d.count != null ? d.count : users.length);
      document.getElementById('assignedCountBadge').textContent = users.length;
      if (!users.length) {
        document.getElementById('assignedTable').innerHTML = '<tr><td colspan="11" class="text-center text-muted py-4">No users assigned to this role</td></tr>';
        return;
      }
      var html = '';
      users.forEach(function(u, idx) {
        var av = u.profile_url || '';
        var st = peopleStats[u.id] || {};
        html += '<tr>' +
          '<td>'+(av ? '<img class="avatar-sm" src="'+esc(av)+'" alt="">' : '')+'</td>' +
          '<td><strong>'+u.id+'</strong></td>' +
          '<td><span class="uid-tag">'+esc(u.unique_user_id||'-')+'</span></td>' +
          '<td>'+tagsChips(u.tags)+'</td>' +
          '<td>'+esc(u.username||'-')+'<br><small class="text-muted">'+esc(u.name||'')+'</small></td>' +
          '<td>'+esc(u.country||'-')+'</td>' +
          '<td>'+fmtNum(st.staff_working)+'<br><small class="text-muted">A '+(st.staff_admin||0)+' · AM '+(st.staff_am||0)+' · BD '+(st.staff_bd||0)+'</small></td>' +
          '<td>'+fmtNum(st.agency_count)+'</td>' +
          '<td>'+fmtNum(st.total_diamonds)+'</td>' +
          '<td><strong>'+esc(u.role_name||'-')+'</strong></td>' +
          '<td class="text-nowrap">' +
            '<button type="button" class="btn btn-sm btn-outline-danger mr-1" onclick="unassignOne('+u.id+','+selectedRoleId+')">Remove Role</button>' +
            (underRolesFor((selectedRole() && selectedRole().name) || u.role_name).length
              ? '<button type="button" class="btn btn-sm btn-primary mr-1" onclick="openAssignUnder('+u.id+')">Assign under</button>'
              : '') +
            '<button type="button" class="btn btn-sm btn-danger mr-1" onclick="openUserPdf('+u.id+')">PDF</button>' +
            '<button type="button" class="btn btn-sm btn-outline-warning mr-1" onclick="openUserTags('+idx+')">Tags</button>' +
            '<button type="button" class="btn btn-sm btn-outline-success mr-1" onclick="openChangeUnique('+idx+')">Change Unique ID</button>' +
          '</td>' +
          '</tr>';
      });
      document.getElementById('assignedTable').innerHTML = html;
    }).catch(function(e) {
      document.getElementById('assignedTable').innerHTML = '<tr><td colspan="11" class="text-danger text-center">'+esc(e.message)+'</td></tr>';
    });
  } else if (c) {
    loadRoleOverview();
  }
}

  function fmtNum(n) {
    var x = Number(n || 0);
    return x.toLocaleString(undefined, { maximumFractionDigits: 2 });
  }

  function peopleTable(list) {
    if (!list || !list.length) return '<p class="text-muted mb-0">None</p>';
    var html = '<div class="table-responsive"><table class="table table-sm table-bordered mb-0"><thead class="thead-light"><tr><th>ID</th><th>Unique</th><th>Name</th><th>Country</th></tr></thead><tbody>';
    list.forEach(function(p) {
      html += '<tr><td>'+p.id+'</td><td>'+esc(p.unique_user_id||'-')+'</td><td>'+esc(p.username||p.name||'-')+'</td><td>'+esc(p.country||'-')+'</td></tr>';
    });
    html += '</tbody></table></div>';
    return html;
  }

  function renderOverview(d) {
    lastOverview = d;
    var s = d.staff || {};
    var t = d.totals || {};
    var w = d.working_under || {};
    var counts = w.counts || {};
    document.getElementById('overviewTitle').textContent =
      (s.username || s.name || ('User #' + s.id)) + ' — ' + (s.country || 'Global');
    var html = '';
    html += '<p class="text-muted mb-3">#'+esc(s.id)+' · '+esc(s.unique_user_id||'-')+' · '+(s.roles||[]).join(', ')+'</p>';
    html += '<div class="row mb-3">';
    html += '<div class="col-md-4 mb-2"><div class="ov-card"><div class="ov-label">Staff working under</div><div class="ov-num">'+fmtNum(t.staff_working)+'</div><small class="text-muted">Admin '+ (counts.admin||0) +' · AM '+(counts.assistant_manager||0)+' · BD '+(counts.bd||0)+'</small></div></div>';
    html += '<div class="col-md-4 mb-2"><div class="ov-card"><div class="ov-label">Agencies</div><div class="ov-num">'+fmtNum(t.agency_count)+'</div><small class="text-muted">Country: '+esc(s.country||'Global')+'</small></div></div>';
    html += '<div class="col-md-4 mb-2"><div class="ov-card"><div class="ov-label">This month diamonds</div><div class="ov-num">'+fmtNum(t.total_diamonds)+'</div><small class="text-muted">'+(d.period_label ? esc(d.period_label)+' · ' : '')+'Same as this user\'s app</small></div></div>';
    html += '</div>';
    html += '<h6>Who is working</h6>';
    html += '<ul class="nav nav-tabs mb-2" role="tablist">';
    html += '<li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#ovAdmin">Admin ('+(counts.admin||0)+')</a></li>';
    html += '<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#ovAm">Assistant Manager ('+(counts.assistant_manager||0)+')</a></li>';
    html += '<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#ovBd">BD ('+(counts.bd||0)+')</a></li>';
    html += '</ul><div class="tab-content mb-4">';
    html += '<div class="tab-pane fade show active" id="ovAdmin">'+peopleTable(w.admin)+'</div>';
    html += '<div class="tab-pane fade" id="ovAm">'+peopleTable(w.assistant_manager)+'</div>';
    html += '<div class="tab-pane fade" id="ovBd">'+peopleTable(w.bd)+'</div>';
    html += '</div>';
    html += '<h6>Agencies + this month diamonds'+(d.period_label ? ' ('+esc(d.period_label)+')' : '')+'</h6>';
    var ag = d.agencies || [];
    if (!ag.length) {
      html += '<p class="text-muted">No agencies in this country.</p>';
    } else {
      html += '<div class="table-responsive"><table class="table table-sm table-hover table-bordered"><thead class="thead-light"><tr><th>ID</th><th>Agency</th><th>Code</th><th>Owner</th><th>Members</th><th>This month</th></tr></thead><tbody>';
      ag.forEach(function(a) {
        html += '<tr><td>'+a.id+'</td><td>'+esc(a.agency_name)+'</td><td>'+esc(a.agency_code||'-')+'</td><td>'+esc(a.owner_username||a.owner_name||a.owner_id)+'</td><td>'+fmtNum(a.member_count)+'</td><td>'+fmtNum(a.total_diamond_coins)+'</td></tr>';
      });
      html += '</tbody></table></div>';
    }
    document.getElementById('overviewBody').innerHTML = html;
    document.getElementById('overviewPdfBtn').disabled = false;
  }

  function buildOverviewPdfHtml(d) {
    var s = d.staff || {};
    var t = d.totals || {};
    var w = d.working_under || {};
    var html = '<div style="font-family:Arial,sans-serif;color:#111">';
    html += '<div style="font-size:20px;font-weight:bold;margin-bottom:4px">Staff overview</div>';
    html += '<div style="margin-bottom:12px;font-size:12px;color:#555">'+esc(s.username||s.name||'')+' · #'+esc(s.id)+' · '+esc(s.unique_user_id||'')+' · '+esc(s.country||'')+' · '+esc(d.generated_at||'')+'</div>';
    html += '<table style="width:100%;border-collapse:collapse;margin-bottom:16px;font-size:12px"><tr>';
    html += '<td style="border:1px solid #ccc;padding:8px"><b>Staff working</b><br>'+fmtNum(t.staff_working)+'</td>';
    html += '<td style="border:1px solid #ccc;padding:8px"><b>Agencies</b><br>'+fmtNum(t.agency_count)+'</td>';
    html += '<td style="border:1px solid #ccc;padding:8px"><b>This month diamonds</b><br>'+fmtNum(t.total_diamonds)+(d.period_label ? '<br><small>'+esc(d.period_label)+'</small>' : '')+'</td>';
    html += '</tr></table>';
    html += '<div style="font-weight:bold;margin:8px 0 4px">Working under (Admin / AM / BD)</div>';
    html += '<table style="width:100%;border-collapse:collapse;font-size:11px;margin-bottom:16px"><thead><tr><th style="border:1px solid #ccc;padding:6px;background:#f0f0f0">Role</th><th style="border:1px solid #ccc;padding:6px;background:#f0f0f0">ID</th><th style="border:1px solid #ccc;padding:6px;background:#f0f0f0">Unique</th><th style="border:1px solid #ccc;padding:6px;background:#f0f0f0">Name</th></tr></thead><tbody>';
    (w.people || []).forEach(function(p) {
      html += '<tr><td style="border:1px solid #ccc;padding:6px">'+esc(p.role_name||p.role_key)+'</td><td style="border:1px solid #ccc;padding:6px">'+p.id+'</td><td style="border:1px solid #ccc;padding:6px">'+esc(p.unique_user_id||'')+'</td><td style="border:1px solid #ccc;padding:6px">'+esc(p.username||p.name||'')+'</td></tr>';
    });
    if (!(w.people || []).length) html += '<tr><td colspan="4" style="border:1px solid #ccc;padding:6px">None</td></tr>';
    html += '</tbody></table>';
    html += '<div style="font-weight:bold;margin:8px 0 4px">Agencies</div>';
    html += '<table style="width:100%;border-collapse:collapse;font-size:11px"><thead><tr><th style="border:1px solid #ccc;padding:6px;background:#f0f0f0">ID</th><th style="border:1px solid #ccc;padding:6px;background:#f0f0f0">Agency</th><th style="border:1px solid #ccc;padding:6px;background:#f0f0f0">Owner</th><th style="border:1px solid #ccc;padding:6px;background:#f0f0f0">Members</th><th style="border:1px solid #ccc;padding:6px;background:#f0f0f0">This month</th></tr></thead><tbody>';
    (d.agencies || []).forEach(function(a) {
      html += '<tr><td style="border:1px solid #ccc;padding:6px">'+a.id+'</td><td style="border:1px solid #ccc;padding:6px">'+esc(a.agency_name)+'</td><td style="border:1px solid #ccc;padding:6px">'+esc(a.owner_username||a.owner_name||'')+'</td><td style="border:1px solid #ccc;padding:6px">'+fmtNum(a.member_count)+'</td><td style="border:1px solid #ccc;padding:6px">'+fmtNum(a.total_diamond_coins)+'</td></tr>';
    });
    if (!(d.agencies || []).length) html += '<tr><td colspan="5" style="border:1px solid #ccc;padding:6px">No agencies</td></tr>';
    html += '</tbody></table></div>';
    return html;
  }

  function buildRolePdfHtml(d) {
    var role = (d && d.role) || {};
    var t = d.totals || {};
    var html = '<div style="font-family:Arial,sans-serif;color:#111">';
    html += '<div style="font-size:20px;font-weight:bold;margin-bottom:4px">'+esc(role.name || 'Role')+' — full report</div>';
    html += '<div style="margin-bottom:12px;font-size:12px;color:#555">Panel App Administrator · '+esc(d.generated_at||'')+'</div>';
    html += '<table style="width:100%;border-collapse:collapse;margin-bottom:16px;font-size:12px"><tr>';
    html += '<td style="border:1px solid #ccc;padding:8px"><b>People in role</b><br>'+fmtNum(t.people)+'</td>';
    html += '<td style="border:1px solid #ccc;padding:8px"><b>Staff working under</b><br>'+fmtNum(t.staff_working)+'</td>';
    html += '<td style="border:1px solid #ccc;padding:8px"><b>Agencies</b><br>'+fmtNum(t.agency_count)+'</td>';
    html += '<td style="border:1px solid #ccc;padding:8px"><b>This month diamonds</b><br>'+fmtNum(t.total_diamonds)+(d.period_label ? '<br><small>'+esc(d.period_label)+'</small>' : '')+'</td>';
    html += '</tr></table>';
    html += '<div style="font-weight:bold;margin:8px 0 4px">'+esc(role.name)+' users</div>';
    html += '<table style="width:100%;border-collapse:collapse;font-size:11px;margin-bottom:16px"><thead><tr>';
    ['ID','Unique','Name','Country','Staff under','Agencies','This month'].forEach(function(h) {
      html += '<th style="border:1px solid #ccc;padding:6px;background:#f0f0f0">'+h+'</th>';
    });
    html += '</tr></thead><tbody>';
    (d.people || []).forEach(function(p) {
      html += '<tr>';
      html += '<td style="border:1px solid #ccc;padding:6px">'+p.id+'</td>';
      html += '<td style="border:1px solid #ccc;padding:6px">'+esc(p.unique_user_id||'')+'</td>';
      html += '<td style="border:1px solid #ccc;padding:6px">'+esc(p.username||p.name||'')+'</td>';
      html += '<td style="border:1px solid #ccc;padding:6px">'+esc(p.country||'')+'</td>';
      html += '<td style="border:1px solid #ccc;padding:6px">'+fmtNum(p.staff_working)+' (A '+ (p.staff_admin||0)+' AM '+(p.staff_am||0)+' BD '+(p.staff_bd||0)+')</td>';
      html += '<td style="border:1px solid #ccc;padding:6px">'+fmtNum(p.agency_count)+'</td>';
      html += '<td style="border:1px solid #ccc;padding:6px">'+fmtNum(p.total_diamonds)+'</td>';
      html += '</tr>';
    });
    if (!(d.people || []).length) html += '<tr><td colspan="7" style="border:1px solid #ccc;padding:6px">None</td></tr>';
    html += '</tbody></table>';
    html += '<div style="font-weight:bold;margin:8px 0 4px">Agencies</div>';
    html += '<table style="width:100%;border-collapse:collapse;font-size:11px"><thead><tr>';
    ['ID','Agency','Country','Owner','Members','This month'].forEach(function(h) {
      html += '<th style="border:1px solid #ccc;padding:6px;background:#f0f0f0">'+h+'</th>';
    });
    html += '</tr></thead><tbody>';
    (d.agencies || []).forEach(function(a) {
      html += '<tr><td style="border:1px solid #ccc;padding:6px">'+a.id+'</td><td style="border:1px solid #ccc;padding:6px">'+esc(a.agency_name)+'</td><td style="border:1px solid #ccc;padding:6px">'+esc(a.country||'')+'</td><td style="border:1px solid #ccc;padding:6px">'+esc(a.owner_username||a.owner_name||'')+'</td><td style="border:1px solid #ccc;padding:6px">'+fmtNum(a.member_count)+'</td><td style="border:1px solid #ccc;padding:6px">'+fmtNum(a.total_diamond_coins)+'</td></tr>';
    });
    if (!(d.agencies || []).length) html += '<tr><td colspan="6" style="border:1px solid #ccc;padding:6px">No agencies</td></tr>';
    html += '</tbody></table></div>';
    return html;
  }

  window.openStaffOverview = function(uid) {
    lastOverview = null;
    document.getElementById('overviewPdfBtn').disabled = true;
    document.getElementById('overviewBody').innerHTML = '<div class="text-muted">Loading…</div>';
    document.getElementById('overviewTitle').textContent = 'Staff overview';
    showModal('overviewModal');
    fetch(OVERVIEW_API + '?user_id=' + encodeURIComponent(uid), { credentials: 'same-origin' })
      .then(function(r){ return r.json(); })
      .then(function(d) {
        if (d.status === 'error') {
          document.getElementById('overviewBody').innerHTML = '<div class="text-danger">'+esc(d.message)+'</div>';
          return;
        }
        renderOverview(d);
      })
      .catch(function(e) {
        document.getElementById('overviewBody').innerHTML = '<div class="text-danger">'+esc(e.message)+'</div>';
      });
  };

  document.getElementById('overviewPdfBtn').addEventListener('click', function() {
    if (!lastOverview || typeof html2pdf !== 'function') {
      alert('Overview not ready');
      return;
    }
    var btn = this;
    btn.disabled = true;
    var s = lastOverview.staff || {};
    var slug = String(s.username || s.id || 'staff').replace(/[^\w\-]+/g, '_');
    var wrap = document.createElement('div');
    wrap.setAttribute('style',
      'position:fixed;left:0;top:0;width:794px;padding:12px;box-sizing:border-box;'
      + 'background:#ffffff;color:#111111;z-index:2147483646;opacity:1;visibility:visible;'
      + 'pointer-events:none;'
    );
    wrap.innerHTML = buildOverviewPdfHtml(lastOverview);
    document.body.appendChild(wrap);
    html2pdf().set({
      margin: [10, 10, 10, 10],
      filename: 'staff-overview-' + slug + '-' + new Date().toISOString().slice(0, 10) + '.pdf',
      image: { type: 'jpeg', quality: 0.98 },
      html2canvas: {
        scale: 2,
        useCORS: true,
        backgroundColor: '#ffffff',
        onclone: function (clonedDoc, el) {
          if (!el) return;
          el.style.setProperty('opacity', '1', 'important');
          el.style.setProperty('color', '#111111', 'important');
          el.style.setProperty('background', '#ffffff', 'important');
          el.querySelectorAll('*').forEach(function (n) {
            n.style.setProperty('color', '#111111', 'important');
          });
        }
      },
      jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' },
      pagebreak: { mode: ['css', 'legacy'] }
    }).from(wrap).save().then(function() {
      if (wrap.parentNode) wrap.parentNode.removeChild(wrap);
      btn.disabled = false;
    }).catch(function(err) {
      if (wrap.parentNode) wrap.parentNode.removeChild(wrap);
      alert(err.message || 'PDF failed');
      btn.disabled = false;
    });
  });

  window.openUserTags = function(idx) {
    var u = lastAssignedUsers[idx];
    if (!u) return;
    currentTagUserId = u.id;
    document.getElementById('tagsModalUser').textContent = '#' + u.id + ' ' + (u.unique_user_id || '');
    document.getElementById('tagsCustom').value = '';
    document.getElementById('tagsResult').style.display = 'none';
    document.getElementById('tagsCatalog').innerHTML = '<div class="col-12 text-muted">Loading…</div>';
    showModal('tagsModal');
    fetch(TAGS_GET + '?user_id=' + encodeURIComponent(u.id)).then(function(r){ return r.json(); }).then(function(d) {
      currentTagRows = d.current_tags || [];
      var have = {};
      (d.tags || []).forEach(function(t) { have[String(t)] = true; });
      var html = '';
      TAG_CATALOG.forEach(function(item) {
        var key = item[0], label = item[1];
        var chk = have[key] ? ' checked' : '';
        html += '<div class="col-md-4 mb-2"><label class="mb-0">' +
          '<input type="checkbox" class="staff-tag-cb" value="'+esc(key)+'"'+chk+'> ' +
          '<span class="user-tag">'+esc(label)+'</span></label></div>';
      });
      document.getElementById('tagsCatalog').innerHTML = html || '<div class="col-12">No catalog</div>';
    }).catch(function(e) {
      document.getElementById('tagsCatalog').innerHTML = '<div class="col-12 text-danger">'+esc(e.message)+'</div>';
    });
  };

  window.saveUserTags = function() {
    var uid = currentTagUserId;
    var box = document.getElementById('tagsResult');
    var btn = document.getElementById('tagsSaveBtn');
    if (!uid) return;
    var selected = [];
    document.querySelectorAll('.staff-tag-cb:checked').forEach(function(cb) { selected.push(cb.value); });
    var custom = document.getElementById('tagsCustom').value.trim();
    if (custom) selected.push(custom);
    var currentNames = {};
    currentTagRows.forEach(function(t) { currentNames[t.tag_name] = true; });
    var toAdd = selected.filter(function(t) { return !currentNames[t]; });
    var toRemove = [];
    currentTagRows.forEach(function(t) {
      if (selected.indexOf(t.tag_name) === -1) toRemove.push(t.id);
    });
    btn.disabled = true;
    var jobs = [];
    var img = document.getElementById('tagsImage');
    var hasImg = img && img.files && img.files[0];
    if (toAdd.length || (hasImg && selected.length)) {
      var fd = new FormData();
      fd.append('user_id', String(uid));
      fd.append('tags', JSON.stringify(toAdd.length ? toAdd : selected));
      if (hasImg) {
        fd.append('tag_image_all', img.files[0], img.files[0].name);
      }
      jobs.push(fetch(TAGS_ADD, { method: 'POST', body: fd, credentials: 'include' }).then(function(r){ return r.json(); }));
    }
    if (toRemove.length) {
      jobs.push(fetch(TAGS_REMOVE, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ user_id: uid, tag_ids: toRemove })
      }).then(function(r){ return r.json(); }));
    }
    Promise.all(jobs.length ? jobs : [Promise.resolve({ status: 'success' })]).then(function(results) {
      var err = results.find(function(x) { return x && x.status === 'error'; });
      box.style.display = 'block';
      box.className = 'alert alert-' + (err ? 'danger' : 'success') + ' mt-3';
      box.textContent = err ? err.message : 'Tags saved';
      if (!err) loadAssigned();
    }).catch(function(e) {
      box.style.display = 'block';
      box.className = 'alert alert-danger mt-3';
      box.textContent = e.message;
    }).finally(function() { btn.disabled = false; });
  };

  window.openAssignUnder = function(staffId) {
    staffId = parseInt(staffId, 10) || 0;
    var u = null;
    lastAssignedUsers.forEach(function(x) { if (parseInt(x.id, 10) === staffId) u = x; });
    var roleName = (selectedRole() && selectedRole().name) || (u && u.role_name) || '';
    var opts = underRolesFor(roleName);
    document.getElementById('suStaffId').value = String(staffId);
    document.getElementById('suStaffLabel').value = staffId + (u && u.unique_user_id ? ' / unique ' + u.unique_user_id : '') + (u && u.username ? ' — ' + u.username : '') + (roleName ? ' · ' + roleName : '');
    document.getElementById('suTargetId').value = '';
    var sel = document.getElementById('suRoleKey');
    sel.innerHTML = opts.map(function(r) {
      return '<option value="'+esc(r.key)+'">'+esc(r.label)+'</option>';
    }).join('') || '<option value="">This staff cannot assign roles</option>';
    var box = document.getElementById('suResult');
    box.style.display = 'none';
    box.textContent = '';
    document.getElementById('suSaveBtn').disabled = !opts.length;
    showModal('staffUnderModal');
  };

  window.saveAssignUnder = function() {
    var staffId = document.getElementById('suStaffId').value;
    var targetId = document.getElementById('suTargetId').value.trim();
    var roleKey = document.getElementById('suRoleKey').value;
    var box = document.getElementById('suResult');
    var btn = document.getElementById('suSaveBtn');
    if (!targetId || !roleKey) {
      box.style.display = 'block';
      box.className = 'alert alert-danger mt-3';
      box.textContent = 'User ID and role required';
      return;
    }
    var fd = new FormData();
    fd.append('action', 'assign_under_staff');
    fd.append('staff_user_id', staffId);
    fd.append('user_id', targetId);
    fd.append('role', roleKey);
    btn.disabled = true;
    box.style.display = 'block';
    box.className = 'alert alert-info mt-3';
    box.textContent = 'Assigning…';
    fetch(OVERVIEW_API, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(parseJsonResponse)
      .then(function(d) {
        box.className = 'alert alert-' + (d.status === 'success' ? 'success' : 'danger') + ' mt-3';
        box.textContent = d.message || d.status;
        if (d.status === 'success') {
          loadAssigned();
        }
      })
      .catch(function(e) {
        box.className = 'alert alert-danger mt-3';
        box.textContent = e.message;
      })
      .finally(function() { btn.disabled = false; });
  };

  window.openChangeUnique = function(idx) {
    var u = lastAssignedUsers[idx];
    if (!u) return;
    document.getElementById('uidTargetId').value = u.id;
    document.getElementById('uidCurrent').value = u.unique_user_id || '';
    document.getElementById('uidNew').value = '';
    document.getElementById('uidResult').style.display = 'none';
    showModal('uidModal');
  };

  window.saveUniqueId = function() {
    var uid = document.getElementById('uidTargetId').value;
    var neu = document.getElementById('uidNew').value.trim();
    var box = document.getElementById('uidResult');
    var btn = document.getElementById('uidSaveBtn');
    if (!uid || !neu) {
      box.style.display = 'block';
      box.className = 'alert alert-danger mt-3';
      box.textContent = 'Enter a new unique ID';
      return;
    }
    if (!/^[A-Za-z0-9]+$/.test(neu)) {
      box.style.display = 'block';
      box.className = 'alert alert-danger mt-3';
      box.textContent = 'Unique ID may contain only English letters and numbers, with no spaces or symbols.';
      return;
    }
    if (neu.length < 1) {
      box.style.display = 'block';
      box.className = 'alert alert-danger mt-3';
      box.textContent = 'Unique ID must contain at least 1 character.';
      return;
    }
    if (neu.length > 12) {
      box.style.display = 'block';
      box.className = 'alert alert-danger mt-3';
      box.textContent = neu + ' is too long (' + neu.length + ' characters). Unique ID must be 1 to 12 characters.';
      return;
    }
    btn.disabled = true;
    var fd = new FormData();
    fd.append('admin_id', ADMIN_ID);
    fd.append('user_id', uid);
    fd.append('new_unique_id', neu);
    fetch(CHANGE_UID_API, { method: 'POST', body: fd }).then(function(r){ return r.json(); }).then(function(d) {
      box.style.display = 'block';
      box.className = 'alert alert-' + (d.status === 'success' ? 'success' : 'danger') + ' mt-3';
      box.textContent = d.message || d.status;
      if (d.status === 'success') {
        loadAssigned();
      }
    }).catch(function(e) {
      box.style.display = 'block';
      box.className = 'alert alert-danger mt-3';
      box.textContent = e.message;
    }).finally(function() { btn.disabled = false; });
  };

  window.showUserJson = function(idx) {
    var u = lastAssignedUsers[idx];
    if (!u) return;
    var payload = {
      status: 'success',
      message: 'OK',
      user_id: u.id,
      role_name: u.role_name,
      role_image_url: u.role_image_url,
      role_png: u.role_png,
      roles: u.roles,
      user: {
        id: u.id,
        user_id: u.id,
        username: u.username,
        name: u.name,
        unique_user_id: u.unique_user_id,
        tags: u.tags || [],
        country: u.country,
        profile_url: u.profile_url,
        role_name: u.role_name,
        roles: u.roles,
        role_image_url: u.role_image_url,
        role_png: u.role_png,
        assigned_roles: u.assigned_roles
      }
    };
    document.getElementById('jsonBox').textContent = JSON.stringify(payload, null, 2);
    showModal('jsonModal');
  };

  window.openPermModal = function(roleName) {
    var name = roleName || (selectedRole() && selectedRole().name);
    var p = ROLE_PERMS[name];
    if (!p) return;
    document.getElementById('permModalTitle').textContent = name + ' — Permissions';
    var html = '<div class="row">';
    html += '<div class="col-md-6 mb-3"><h6 class="text-success">Allowed</h6><ul class="perm-list">';
    p.allowed.forEach(function(x) { html += '<li>' + esc(x) + '</li>'; });
    html += '</ul></div><div class="col-md-6 mb-3"><h6 class="text-danger">Blocked</h6><ul class="perm-list">';
    (p.blocked || []).forEach(function(x) { html += '<li>' + esc(x) + '</li>'; });
    html += '</ul></div></div>';
    document.getElementById('permModalBody').innerHTML = html;
    showModal('permModal');
  };

  window.searchUsers = function() {
    var q = document.getElementById('userSearch').value.trim();
    if (!q) {
      alert('Enter a search ID, unique ID, or name');
      return;
    }
    fetch(API + '?action=users_list&search=' + encodeURIComponent(q)).then(function(r){ return r.json(); }).then(function(d) {
      var rows = d.users || [];
      var html = '';
      rows.forEach(function(u) {
        html += '<tr>' +
          '<td>'+u.id+'</td>' +
          '<td><span class="uid-tag">'+esc(u.unique_user_id||'-')+'</span></td>' +
          '<td>'+esc(u.username||u.name||'-')+'</td>' +
          '<td>'+esc(u.country||'-')+'</td>' +
          '<td>'+esc(u.role_name||'-')+'</td>' +
          '<td>'+rolesChips(u.roles, u.id)+'</td>' +
          '<td class="text-nowrap">' +
            '<button class="btn btn-sm btn-success mr-1" onclick="assignToUser('+u.id+')">Assign selected role</button>' +
            (selectedRoleId ? '<button class="btn btn-sm btn-outline-danger" onclick="unassignOne('+u.id+','+selectedRoleId+')">Remove selected role</button>' : '') +
          '</td>' +
          '</tr>';
      });
      document.getElementById('usersTable').innerHTML = html || '<tr><td colspan="7" class="text-center text-muted">No users</td></tr>';
    });
  };

  window.assignToUser = function(uid) {
    var rid = document.getElementById('assignRoleSelect').value || selectedRoleId;
    if (!rid) return alert('Select a role');
    var fd = new FormData();
    fd.append('action', 'assign');
    fd.append('user_id', uid);
    fd.append('role_id', rid);
    fetch(API, { method: 'POST', body: fd }).then(function(r){ return r.json(); }).then(function(d) {
      alert(d.message || d.status);
      loadRoles().then(loadAssigned);
      searchUsers();
    });
  };

  window.unassignOne = function(uid, rid) {
    if (!uid || !rid) return alert('Select a role first');
    if (!confirm('Remove this role from user #' + uid + '?')) return;
    var fd = new FormData();
    fd.append('action', 'unassign');
    fd.append('user_id', uid);
    fd.append('role_id', rid);
    fetch(API, { method: 'POST', body: fd }).then(function(r){ return r.json(); }).then(function(d) {
      alert(d.message || (d.status === 'success' ? 'Role removed' : 'Failed'));
      loadRoles().then(loadAssigned);
      if (document.getElementById('userSearch').value.trim()) searchUsers();
    });
  };

  document.getElementById('roleSelect').addEventListener('change', function() {
    selectedRoleId = this.value;
    document.getElementById('assignRoleSelect').value = selectedRoleId;
    fillRoleCards();
    loadAssigned();
  });
  function hideModal(id) {
    if (window.jQuery) jQuery('#' + id).modal('hide');
    else document.getElementById(id).style.display = 'none';
  }
  function syncResetCountryBtn() {
    var btn = document.getElementById('btnResetCountry');
    if (btn) btn.disabled = !selectedCountry();
  }
  function loadCountries(keepValue) {
    return fetch(OVERVIEW_API + '?list_countries=1', { credentials: 'same-origin' })
      .then(parseJsonResponse)
      .then(function(d) {
        var sel = document.getElementById('countrySelect');
        if (!sel) return;
        sel.innerHTML = '<option value="">All countries</option>';
        (d.countries || []).forEach(function(c) {
          var opt = document.createElement('option');
          opt.value = c;
          opt.textContent = c;
          sel.appendChild(opt);
        });
        if (keepValue) sel.value = keepValue;
        syncResetCountryBtn();
      })
      .catch(function() {});
  }

  document.getElementById('countrySelect').addEventListener('change', function() {
    syncResetCountryBtn();
    loadAssigned();
  });
  var resetBtn = document.getElementById('btnResetCountry');
  if (resetBtn) {
    resetBtn.addEventListener('click', function() {
      var c = selectedCountry();
      if (!c) return alert('Select a country first');
      document.getElementById('resetCountryName').textContent = c;
      showModal('resetCountryModal');
    });
  }
  var confirmResetBtn = document.getElementById('btnConfirmResetCountry');
  if (confirmResetBtn) {
    confirmResetBtn.addEventListener('click', function() {
      var c = selectedCountry();
      if (!c) return;
      confirmResetBtn.disabled = true;
      var fd = new FormData();
      fd.append('action', 'reset_country_roles');
      fd.append('country', c);
      fetch(OVERVIEW_API, { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(parseJsonResponse)
        .then(function(d) {
          hideModal('resetCountryModal');
          if (d.status !== 'success') {
            alert(d.message || 'Reset failed');
            return;
          }
          alert(d.message || 'Country roles reset');
          return loadCountries('').then(function() {
            return loadRoles().then(function() {
              loadAssigned();
              loadRoleOverview();
              if (document.getElementById('userSearch').value.trim()) searchUsers();
            });
          });
        })
        .catch(function(e) {
          hideModal('resetCountryModal');
          alert(e && e.message ? e.message : 'Reset failed');
        })
        .finally(function() {
          confirmResetBtn.disabled = false;
        });
    });
  }
  document.getElementById('btnLoadAssigned').addEventListener('click', loadAssigned);
  document.getElementById('btnRolePdf').addEventListener('click', function() { openRolePdf(); });
  var topPdf = document.getElementById('btnRolePdfTop');
  if (topPdf) topPdf.addEventListener('click', function() { openRolePdf(); });
  document.getElementById('btnPerms').addEventListener('click', function() { openPermModal(); });
  document.getElementById('assignedSearch').addEventListener('keydown', function(e) {
    if (e.key === 'Enter') loadAssigned();
  });
  document.getElementById('userSearch').addEventListener('keydown', function(e) {
    if (e.key === 'Enter') searchUsers();
  });

  loadRoles();
  loadCountries('');
})();
</script>

<?php foot(); ?>
