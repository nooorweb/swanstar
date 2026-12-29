<?php
session_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

// Ensure logged in
if (!isset($_SESSION['user_id'])) {
  header('Location: ../../../login/');
  exit();
}

head();

if (!check_access('sub_admin_manage')) {
    echo '<div class="alert alert-danger"><i class="mdi mdi-lock"></i> You do not have permission to manage sub-admins.</div>';
    foot();
    exit;
}

$adminManagerUrl = admin_manager_url();
$isGodAdmin = admin_is_super_admin();
$isCountrySuperAdmin = admin_is_country_super_admin();
$lockedCountry = $isCountrySuperAdmin ? admin_get_country() : '';
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<div class="main-panel">
  <div class="content-wrapper">
    
    <div class="row">
      <div class="col-12 grid-margin stretch-card">
        <div class="card">
          <div class="card-body">
            <h4 class="card-title"><i class="fas fa-user-plus"></i> Create Sub Admin</h4>
            <p class="card-description">Create a new user and assign specific page permissions.</p>
            
            <form id="createSubAdminForm">
              <input type="hidden" name="action" value="create_sub_admin">
              
              <div class="row">
                  <div class="col-md-4 form-group">
                    <label>Username <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="username" placeholder="Enter Username" required>
                  </div>

                  <div class="col-md-4 form-group">
                    <label>Password <span class="text-danger">*</span></label>
                    <input type="password" class="form-control" name="password" placeholder="Enter Password" required>
                  </div>

                  <div class="col-md-4 form-group">
                    <label>Country Access</label>
                    <?php renderCountryAccessPicker('create_country_access'); ?>
                  </div>
                  <?php if ($isGodAdmin || $isCountrySuperAdmin): ?>
                  <div class="col-md-4 form-group">
                    <label>Role</label>
                    <select name="role" class="form-control">
                      <option value="sub_admin" selected>Sub-Admin</option>
                      <option value="assistant_manager">Assistant Manager</option>
                      <option value="bd">BD</option>
                      <option value="cs_team">CS Team</option>
                      <option value="customer_service">Customer Service</option>
                      <?php if ($isGodAdmin): ?>
                      <option value="super_admin">Super Admin (Country)</option>
                      <?php endif; ?>
                    </select>
                    <small class="text-muted"><?php echo $isCountrySuperAdmin ? 'Staff will be created for your country only. You can only assign permissions you have.' : 'Assistant Manager, CS Team, and Customer Service are permission-based staff roles. Country Super Admin does not receive every page — only the pages assigned to them.'; ?></small>
                  </div>
                  <?php endif; ?>
              </div>

              <?php renderPermissionsUI('create_permissions'); ?>

              <div class="d-flex justify-content-start mt-3">
                  <button type="submit" class="btn btn-primary text-white me-2" id="submitBtn">
                      <i class="fas fa-check-circle"></i> Create User
                  </button>
                  <button type="reset" class="btn btn-light">Reset</button>
              </div>
            </form>
            
            <div id="responseMessage" class="mt-3"></div>

          </div>
        </div>
      </div>
    </div>

    <div class="row mt-4">
      <div class="col-12 grid-margin stretch-card">
        <div class="card">
          <div class="card-body">
            <h4 class="card-title"><i class="fas fa-users-cog"></i> Manage Existing Users</h4>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Username</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Country</th>
                            <th>Permissions</th>
                            <th>Created At</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody id="adminsTableBody">
                        <tr><td colspan="8" class="text-center">Loading...</td></tr>
                    </tbody>
                </table>
            </div>
          </div>
        </div>
      </div>
    </div>

  </div>
</div>

<div class="modal fade" id="editUserModal" tabindex="-1" aria-labelledby="editUserModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-xl"> <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title" id="editUserModalLabel"><i class="fas fa-edit"></i> Edit User & Permissions</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        
        <form id="editSubAdminForm">
            <input type="hidden" name="action" value="update_sub_admin">
            <input type="hidden" name="id" id="edit_id">

            <div class="row">
                <div class="col-md-4 form-group">
                <label>Username <span class="text-danger">*</span></label>
                <input type="text" class="form-control" name="username" id="edit_username" required>
                </div>

                <div class="col-md-4 form-group">
                <label>Password <small class="text-muted">(Leave blank to keep current)</small></label>
                <input type="password" class="form-control" name="password" id="edit_password" placeholder="New Password">
                <div class="form-text text-warning">Changing password will suspend this sub-admin until you turn access ON.</div>
                </div>

                <div class="col-md-4 form-group">
                <label>Country Access</label>
                <?php renderCountryAccessPicker('edit_country_access'); ?>
                </div>
            </div>

            <?php renderPermissionsUI(); ?>

            <div class="mt-3 text-end">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-success text-white" id="updateBtn">
                    <i class="fas fa-save"></i> Save Changes
                </button>
            </div>
        </form>

      </div>
    </div>
  </div>
</div>

<?php
function getCountryAccessCountries() {
    return [
        'Afghanistan', 'Albania', 'Algeria', 'Andorra', 'Angola', 'Antigua and Barbuda', 'Argentina',
        'Armenia', 'Australia', 'Austria', 'Azerbaijan', 'Bahamas', 'Bahrain', 'Bangladesh', 'Barbados',
        'Belarus', 'Belgium', 'Belize', 'Benin', 'Bhutan', 'Bolivia', 'Bosnia and Herzegovina',
        'Botswana', 'Brazil', 'Brunei', 'Bulgaria', 'Burkina Faso', 'Burundi', 'Cabo Verde', 'Cambodia',
        'Cameroon', 'Canada', 'Central African Republic', 'Chad', 'Chile', 'China', 'Colombia', 'Comoros',
        'Congo', 'Costa Rica', 'Croatia', 'Cuba', 'Cyprus', 'Czech Republic', 'Denmark', 'Djibouti',
        'Dominica', 'Dominican Republic', 'Ecuador', 'Egypt', 'El Salvador', 'Equatorial Guinea',
        'Eritrea', 'Estonia', 'Eswatini', 'Ethiopia', 'Fiji', 'Finland', 'France', 'Gabon', 'Gambia',
        'Georgia', 'Germany', 'Ghana', 'Greece', 'Grenada', 'Guatemala', 'Guinea', 'Guinea-Bissau',
        'Guyana', 'Haiti', 'Honduras', 'Hungary', 'Iceland', 'India', 'Indonesia', 'Iran', 'Iraq',
        'Ireland', 'Israel', 'Italy', 'Jamaica', 'Japan', 'Jordan', 'Kazakhstan', 'Kenya', 'Kiribati',
        'Kuwait', 'Kyrgyzstan', 'Laos', 'Latvia', 'Lebanon', 'Lesotho', 'Liberia', 'Libya',
        'Liechtenstein', 'Lithuania', 'Luxembourg', 'Madagascar', 'Malawi', 'Malaysia', 'Maldives',
        'Mali', 'Malta', 'Marshall Islands', 'Mauritania', 'Mauritius', 'Mexico', 'Micronesia',
        'Moldova', 'Monaco', 'Mongolia', 'Montenegro', 'Morocco', 'Mozambique', 'Myanmar', 'Namibia',
        'Nauru', 'Nepal', 'Netherlands', 'New Zealand', 'Nicaragua', 'Niger', 'Nigeria', 'North Korea',
        'North Macedonia', 'Norway', 'Oman', 'Pakistan', 'Palau', 'Palestine', 'Panama',
        'Papua New Guinea', 'Paraguay', 'Peru', 'Philippines', 'Poland', 'Portugal', 'Qatar', 'Romania',
        'Russia', 'Rwanda', 'Saint Kitts and Nevis', 'Saint Lucia', 'Saint Vincent and the Grenadines',
        'Samoa', 'San Marino', 'Sao Tome and Principe', 'Saudi Arabia', 'Senegal', 'Serbia',
        'Seychelles', 'Sierra Leone', 'Singapore', 'Slovakia', 'Slovenia', 'Solomon Islands', 'Somalia',
        'South Africa', 'South Korea', 'South Sudan', 'Spain', 'Sri Lanka', 'Sudan', 'Suriname',
        'Sweden', 'Switzerland', 'Syria', 'Taiwan', 'Tajikistan', 'Tanzania', 'Thailand', 'Timor-Leste',
        'Togo', 'Tonga', 'Trinidad and Tobago', 'Tunisia', 'Turkey', 'Turkmenistan', 'Tuvalu', 'Uganda',
        'Ukraine', 'United Arab Emirates', 'United Kingdom', 'United States', 'Uruguay', 'Uzbekistan',
        'Vanuatu', 'Vatican City', 'Venezuela', 'Vietnam', 'Yemen', 'Zambia', 'Zimbabwe',
    ];
}

function getCountryAccessOptions() {
    $options = [
        ['value' => 'Global', 'label' => 'Global (All Countries)'],
    ];

    foreach (getCountryAccessCountries() as $country) {
        $options[] = ['value' => $country, 'label' => $country];
    }

    return $options;
}

function renderCountryAccessOptions() {
    foreach (getCountryAccessOptions() as $option) {
        $value = htmlspecialchars($option['value'], ENT_QUOTES, 'UTF-8');
        $label = htmlspecialchars($option['label'], ENT_QUOTES, 'UTF-8');
        echo '<option value="' . $value . '">' . $label . '</option>';
    }
}

function renderCountryAccessPicker($id) {
    $escapedId = htmlspecialchars($id, ENT_QUOTES, 'UTF-8');
    echo '<div class="country-access-picker" id="' . $escapedId . '">';
    echo '<input type="hidden" class="country-access-value" name="country" value="Global">';
    echo '<input type="text" class="form-control country-access-search" value="Global (All Countries)" placeholder="Search country" autocomplete="off">';
    echo '<div class="country-access-menu shadow-sm"></div>';
    echo '</div>';
}

/**
 * Permission checkboxes. God admin sees every key. Other staff only see keys they already have.
 */
function renderPermissionsUI($fieldName = 'permissions') {
    $fieldName = preg_replace('/[^a-z_]/', '', (string) $fieldName) ?: 'permissions';
    $fieldAttr = htmlspecialchars($fieldName . '[]', ENT_QUOTES, 'UTF-8');
    $isGod = admin_is_super_admin();
    $groups = function_exists('admin_permission_catalog')
        ? admin_permission_catalog()
        : [];
    $visibleGroups = [];
    foreach ($groups as $title => $items) {
        $visible = [];
        foreach ($items as $key => $label) {
            if ($isGod || check_access($key)) {
                $visible[$key] = $label;
            }
        }
        if ($visible !== []) {
            $visibleGroups[$title] = $visible;
        }
    }
?>
<div class="form-group mt-4">
    <label class="mb-3 badge badge-outline-primary" style="font-size: 1rem;">
        <strong><i class="fas fa-lock"></i> Assign Page Permissions</strong>
    </label>
    <?php if (!$isGod): ?>
    <p class="text-muted small">You can only assign pages you already have access to. The owner account can assign every page.</p>
    <?php else: ?>
    <p class="text-muted small">Only checked permissions are granted. Sub-admins do not receive any extra pages automatically.</p>
    <?php endif; ?>
    <?php if ($visibleGroups === []): ?>
    <div class="alert alert-secondary">No pages available to assign for your account.</div>
    <?php else: ?>
    <div class="row">
        <?php foreach ($visibleGroups as $title => $items): ?>
        <div class="col-md-3 mb-3">
            <div class="card bg-light border-0">
                <div class="card-body p-3">
                    <h6 class="font-weight-bold text-primary"><?php echo htmlspecialchars($title); ?></h6>
                    <hr class="mt-1 mb-2">
                    <?php foreach ($items as $key => $label): ?>
                    <div class="form-check"><label><input type="checkbox" name="<?php echo $fieldAttr; ?>" value="<?php echo htmlspecialchars($key); ?>"> <?php echo htmlspecialchars($label); ?></label></div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
        <div class="col-md-3 mb-3">
            <div class="card border-0 mt-2">
                <div class="card-body p-3 text-center">
                    <button type="button" class="btn btn-outline-primary btn-block w-100 mb-2" onclick="var f=this.closest('form');if(f)f.querySelectorAll('input[type=checkbox][name=&quot;<?php echo $fieldName; ?>[]&quot;]').forEach(c=>c.checked=true);">
                        <i class="fas fa-check-double"></i> Select All
                    </button>
                    <button type="button" class="btn btn-outline-danger btn-block w-100" onclick="var f=this.closest('form');if(f)f.querySelectorAll('input[type=checkbox][name=&quot;<?php echo $fieldName; ?>[]&quot;]').forEach(c=>c.checked=false);">
                        <i class="fas fa-times"></i> Deselect All
                    </button>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php } ?>

<style>
.country-access-picker {
    position: relative;
}

.country-access-picker::after {
    content: "▼";
    color: #6c757d;
    font-size: 10px;
    pointer-events: none;
    position: absolute;
    right: 12px;
    top: 17px;
}

.country-access-search {
    padding-right: 2rem;
}

.country-access-menu {
    background: #fff;
    border: 1px solid #dee2e6;
    border-radius: 0.375rem;
    display: none;
    left: 0;
    max-height: 240px;
    overflow-y: auto;
    position: absolute;
    right: 0;
    top: calc(100% + 4px);
    z-index: 1065;
}

.country-access-picker.is-open .country-access-menu {
    display: block;
}

.country-access-option {
    background: #fff;
    border: 0;
    color: #212529;
    display: block;
    padding: 0.5rem 0.75rem;
    text-align: left;
    width: 100%;
}

.country-access-option:hover,
.country-access-option:focus {
    background: #f1f5f9;
    outline: none;
}

.country-access-empty {
    color: #6c757d;
    padding: 0.65rem 0.75rem;
}
</style>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
const COUNTRY_ACCESS_OPTIONS = <?php echo json_encode(getCountryAccessOptions(), JSON_UNESCAPED_SLASHES); ?>;

const ADMIN_MANAGER_URL = <?php echo json_encode($adminManagerUrl, JSON_UNESCAPED_SLASHES); ?>;
const LOCKED_COUNTRY = <?php echo json_encode($lockedCountry); ?>;

$(document).ready(function() {
    function escapeHtml(value) {
        return String(value || '').replace(/[&<>"']/g, function(char) {
            return {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            }[char];
        });
    }

    function normalizeCountryAccessValue(value) {
        if(value === 'USA') return 'United States';
        if(value === 'UAE') return 'United Arab Emirates';
        return value || 'Global';
    }

    function findCountryAccessOption(value) {
        const normalizedValue = normalizeCountryAccessValue(value);
        return COUNTRY_ACCESS_OPTIONS.find(function(option) {
            return option.value.toLowerCase() === normalizedValue.toLowerCase();
        });
    }

    function renderCountryAccessMenu($picker, query) {
        const safeQuery = (query || '').trim().toLowerCase();
        const matches = COUNTRY_ACCESS_OPTIONS.filter(function(option) {
            return option.label.toLowerCase().includes(safeQuery) || option.value.toLowerCase().includes(safeQuery);
        });

        const $menu = $picker.find('.country-access-menu');
        if(matches.length === 0) {
            $menu.html('<div class="country-access-empty">No countries found</div>');
            return;
        }

        $menu.html(matches.map(function(option) {
            return '<button type="button" class="country-access-option" data-value="' + escapeHtml(option.value) + '">' + escapeHtml(option.label) + '</button>';
        }).join(''));
    }

    function setCountryAccessValue(pickerId, value) {
        const $picker = $('#' + pickerId);
        const option = findCountryAccessOption(value) || COUNTRY_ACCESS_OPTIONS[0];
        $picker.find('.country-access-value').val(option.value);
        $picker.find('.country-access-search').val(option.label);
        renderCountryAccessMenu($picker, option.label);
    }

    function finalizeCountryAccessValue(pickerId) {
        const $picker = $('#' + pickerId);
        const typedOption = findCountryAccessOption($picker.find('.country-access-search').val().trim());
        if(typedOption) {
            setCountryAccessValue(pickerId, typedOption.value);
            return;
        }

        const savedOption = findCountryAccessOption($picker.find('.country-access-value').val());
        setCountryAccessValue(pickerId, savedOption ? savedOption.value : 'Global');
    }

    function initCountryAccessPicker(pickerId) {
        const $picker = $('#' + pickerId);
        if(!$picker.length) return;

        renderCountryAccessMenu($picker, '');

        $picker.find('.country-access-search').on('focus input', function() {
            $picker.addClass('is-open');
            renderCountryAccessMenu($picker, $(this).val());
        });

        $picker.find('.country-access-search').on('input', function() {
            const option = findCountryAccessOption($(this).val().trim());
            $picker.find('.country-access-value').val(option ? option.value : '');
        });

        $picker.find('.country-access-search').on('keydown', function(event) {
            if(event.key === 'Escape') {
                $picker.removeClass('is-open');
                this.blur();
            }
        });

        $picker.find('.country-access-menu').on('click', '.country-access-option', function() {
            setCountryAccessValue(pickerId, $(this).data('value'));
            $picker.removeClass('is-open');
        });
    }

    initCountryAccessPicker('create_country_access');
    initCountryAccessPicker('edit_country_access');

    if (LOCKED_COUNTRY) {
        setCountryAccessValue('create_country_access', LOCKED_COUNTRY);
        setCountryAccessValue('edit_country_access', LOCKED_COUNTRY);
        $('.country-access-search').prop('readonly', true).css('background', '#f1f3f5');
        $('.country-access-picker').css('pointer-events', 'none');
    }

    $('#createSubAdminForm').on('reset', function() {
        setTimeout(function() {
            setCountryAccessValue('create_country_access', LOCKED_COUNTRY || 'Global');
        }, 0);
    });

    $(document).on('click', function(event) {
        $('.country-access-picker').each(function() {
            if(!this.contains(event.target)) {
                const $picker = $(this);
                $picker.removeClass('is-open');

                const option = findCountryAccessOption($picker.find('.country-access-search').val().trim());
                if(!option) {
                    setCountryAccessValue(this.id, $picker.find('.country-access-value').val() || 'Global');
                }
            }
        });
    });
    
    // 1. Load Admins on Page Load
    loadAdmins();

    // 2. Handle Create Form Submit
    $('#createSubAdminForm').on('submit', function(e) {
        e.preventDefault();
        finalizeCountryAccessValue('create_country_access');
        var btn = $('#submitBtn');
        var originalText = btn.html();
        btn.html('<i class="fas fa-spinner fa-spin"></i> Processing...').prop('disabled', true);

        $.ajax({
            url: ADMIN_MANAGER_URL,
            type: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            success: function(response) {
                btn.html(originalText).prop('disabled', false);
                if(response.status === 'success') {
                    let extra = '';
                    if (response.login_url) {
                        extra = '<br><strong>Login URL:</strong> <a href="'+response.login_url+'" target="_blank">'+response.login_url+'</a>';
                    }
                    if (response.username) {
                        extra += '<br><strong>Username:</strong> ' + response.username;
                    }
                    $('#responseMessage').html('<div class="alert alert-success">'+response.message+extra+'</div>');
                    $('#createSubAdminForm')[0].reset();
                    setCountryAccessValue('create_country_access', LOCKED_COUNTRY || 'Global');
                    loadAdmins(); 
                } else {
                    $('#responseMessage').html('<div class="alert alert-danger">'+response.message+'</div>');
                }
            },
            error: function() {
                btn.html(originalText).prop('disabled', false);
                $('#responseMessage').html('<div class="alert alert-danger">System Error</div>');
            }
        });
    });

    // 3. Handle Edit Form Submit
    $('#editSubAdminForm').on('submit', function(e) {
        e.preventDefault();
        finalizeCountryAccessValue('edit_country_access');
        var btn = $('#updateBtn');
        var originalText = btn.html();
        btn.html('<i class="fas fa-spinner fa-spin"></i> Saving...').prop('disabled', true);

        $.ajax({
            url: ADMIN_MANAGER_URL,
            type: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            success: function(response) {
                btn.html(originalText).prop('disabled', false);
                if(response.status === 'success') {
                    alert(response.message);
                    $('#editUserModal').modal('hide');
                    loadAdmins();
                } else {
                    alert('Error: ' + response.message);
                }
            },
            error: function() {
                btn.html(originalText).prop('disabled', false);
                alert('System Error updating user.');
            }
        });
    });

    // 4. Function to Fetch Admins
    function loadAdmins() {
        $.ajax({
            url: ADMIN_MANAGER_URL,
            type: 'POST',
            data: { action: 'fetch_admins' },
            dataType: 'json',
            success: function(response) {
                if(response.status === 'success') {
                    let html = '';
                    if(response.data && response.data.length > 0) {
                        response.data.forEach(function(user) {
                            let badgeClass = (user.role === 'admin') ? 'badge-warning' : 'badge-info';
                            let isActive = parseInt(user.is_active, 10) === 1;
                            let statusBadge = (user.role === 'admin')
                                ? '<span class="badge badge-success">Active</span>'
                                : (isActive
                                    ? '<span class="badge badge-success">ON</span>'
                                    : '<span class="badge badge-danger">OFF / Suspended</span>');
                            let actions = '';
                            
                            if(user.role !== 'admin') {
                                const toggleLabel = isActive ? 'Off' : 'On';
                                const toggleClass = isActive ? 'btn-warning' : 'btn-success';
                                const nextState = isActive ? 0 : 1;
                                actions = `
                                    <button class="btn btn-primary btn-sm text-white" onclick="openEditModal(${user.id})" title="Edit Permissions">
                                        <i class="fas fa-edit"></i> Edit
                                    </button>
                                    <button class="btn ${toggleClass} btn-sm text-white" onclick="toggleUser(${user.id}, ${nextState})" title="Turn ${toggleLabel}">
                                        <i class="fas fa-power-off"></i> ${toggleLabel}
                                    </button>
                                    <button class="btn btn-danger btn-sm text-white" onclick="deleteUser(${user.id})" title="Suspend / Revoke Access">
                                        <i class="fas fa-ban"></i> Suspend
                                    </button>
                                `;
                            } else {
                                actions = '<span class="badge badge-secondary">Super Admin</span>';
                            }

                            // Truncate long permissions for display
                            let permText = user.permissions || 'None';
                            if(permText.length > 40) permText = permText.substring(0, 40) + '...';

                            html += `<tr>
                                        <td>${user.id}</td>
                                        <td><strong>${user.username}</strong></td>
                                        <td><label class="badge ${badgeClass}">${user.role}</label></td>
                                        <td>${statusBadge}</td>
                                        <td>${user.country}</td>
                                        <td title="${user.permissions}"><small>${permText}</small></td>
                                        <td>${user.created_at}</td>
                                        <td><div class="btn-group">${actions}</div></td>
                                     </tr>`;
                        });
                    } else {
                        html = '<tr><td colspan="8" class="text-center">No users found.</td></tr>';
                    }
                    $('#adminsTableBody').html(html);
                }
            }
        });
    }

    // 5. Open Edit Modal & Populate Data
    window.openEditModal = function(id) {
        // Reset form first
        $('#editSubAdminForm')[0].reset();
        // Uncheck all boxes in modal
        $('#editSubAdminForm input[type=checkbox]').prop('checked', false);

        $.ajax({
            url: ADMIN_MANAGER_URL,
            type: 'POST',
            data: { action: 'get_admin_details', id: id },
            dataType: 'json',
            success: function(response) {
                if(response.status === 'success') {
                    let user = response.data;
                    
                    // Fill inputs
                    $('#edit_id').val(user.id);
                    $('#edit_username').val(user.username);
                    setCountryAccessValue('edit_country_access', user.country);
                    
                    // Check permissions
                    if(user.permissions && user.permissions.length > 0) {
                        user.permissions.forEach(function(permKey) {
                            // Find checkbox in the edit form with this value and check it
                            $(`#editSubAdminForm input[value="${permKey}"]`).prop('checked', true);
                        });
                    }
                    
                    // Show Modal
                    var myModal = new bootstrap.Modal(document.getElementById('editUserModal'));
                    myModal.show();
                } else {
                    alert('Error fetching user data: ' + response.message);
                }
            }
        });
    }

    window.toggleUser = function(id, isActive) {
        const label = isActive === 1 ? 'ON' : 'OFF';
        if (!confirm('Turn this sub-admin ' + label + '?')) return;
        $.ajax({
            url: ADMIN_MANAGER_URL,
            type: 'POST',
            data: { action: 'toggle_admin', id: id, is_active: isActive },
            dataType: 'json',
            success: function(response) {
                if (response.status === 'success') {
                    loadAdmins();
                } else {
                    alert('Error: ' + response.message);
                }
            },
            error: function() {
                alert('System Error toggling user.');
            }
        });
    };

    // 6. Suspend User (soft revoke)
    window.deleteUser = function(id) {
        if(confirm("Suspend this sub-admin? They will see a policy violation message on login.")) {
            $.ajax({
                url: ADMIN_MANAGER_URL,
                type: 'POST',
                data: { action: 'delete_admin', id: id },
                dataType: 'json',
                success: function(response) {
                    if(response.status === 'success') {
                        loadAdmins(); 
                    } else {
                        alert("Error: " + response.message);
                    }
                }
            });
        }
    }
});
</script>

<?php
foot();
?>



