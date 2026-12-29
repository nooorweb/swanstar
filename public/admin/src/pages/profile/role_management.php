<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
head();
?>

<div class="row">
        <div class="col-12">
          <h2 class="mb-4"><i class="mdi mdi-shield-account menu-icon"></i> Role Management</h2>
        </div>
      </div>

<script src="https://cdn.jsdelivr.net/npm/svgaplayerweb@2.3.1/build/svga.min.js"></script>
<style>
.svga-canvas { max-width:60px; max-height:60px; border-radius:4px; display:inline-block; vertical-align:middle; }
.svga-preview { max-width:120px; max-height:120px; }
</style>

      <!-- Create/Edit Role Form -->
      <div class="row">
        <div class="col-lg-5 grid-margin stretch-card">
          <div class="card">
            <div class="card-body">
              <h4 class="card-title" id="formTitle">Create New Role</h4>
              <input type="hidden" id="editRoleId" value="">
              <div class="form-group">
                <label>Role Name <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="roleName" placeholder="e.g. VIP Gold, Elite Squad">
              </div>
              <div class="form-group">
                <label>Role PNG (Flutter badge)</label>
                <input type="file" id="pngInput" accept="image/png,image/jpeg,image/webp,image/gif" style="display:none">
                <div class="input-group col-xs-12">
                  <input type="text" class="form-control file-upload-info" disabled placeholder="PNG for app (profile / name)">
                  <span class="input-group-append">
                    <button class="file-upload-browse btn btn-primary" onclick="document.getElementById('pngInput').click()">Upload</button>
                  </span>
                </div>
                <div id="pngPreview" class="mt-2"></div>
              </div>
              <div class="form-group">
                <label>Frame Asset</label>
                <input type="file" id="frameInput" accept="image/*,.svga" style="display:none">
                <div class="input-group col-xs-12">
                  <input type="text" class="form-control file-upload-info" disabled placeholder="SVGA/PNG/JPEG/GIF">
                  <span class="input-group-append">
                    <button class="file-upload-browse btn btn-primary" onclick="document.getElementById('frameInput').click()">Upload</button>
                  </span>
                </div>
                <div id="framePreview" class="mt-2"></div>
              </div>
              <div class="form-group">
                <label>Badge Asset</label>
                <input type="file" id="badgeInput" accept="image/*,.svga" style="display:none">
                <div class="input-group col-xs-12">
                  <input type="text" class="form-control file-upload-info" disabled placeholder="SVGA/PNG/JPEG/GIF">
                  <span class="input-group-append">
                    <button class="file-upload-browse btn btn-primary" onclick="document.getElementById('badgeInput').click()">Upload</button>
                  </span>
                </div>
                <div id="badgePreview" class="mt-2"></div>
              </div>
              <div class="form-group">
                <label>Tag Asset</label>
                <input type="file" id="tagInput" accept="image/*,.svga" style="display:none">
                <div class="input-group col-xs-12">
                  <input type="text" class="form-control file-upload-info" disabled placeholder="SVGA/PNG/JPEG/GIF">
                  <span class="input-group-append">
                    <button class="file-upload-browse btn btn-primary" onclick="document.getElementById('tagInput').click()">Upload</button>
                  </span>
                </div>
                <div id="tagPreview" class="mt-2"></div>
              </div>
              <button class="btn btn-success mr-2" onclick="saveRole()">Save Role</button>
              <button class="btn btn-light" onclick="resetForm()">Cancel</button>
            </div>
          </div>
        </div>

        <!-- Roles Card Table -->
        <div class="col-lg-7 grid-margin stretch-card">
          <div class="card">
            <div class="card-body">
              <h4 class="card-title">All Roles</h4>
              <div class="table-responsive">
                <table class="table table-hover">
                  <thead>
                    <tr><th>Name</th><th>PNG</th><th>Frame</th><th>Badge</th><th>Tag</th><th>Users</th><th>Action</th></tr>
                  </thead>
                  <tbody id="rolesTable"></tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Users Table with Assign -->
      <div class="row">
        <div class="col-12 grid-margin stretch-card">
          <div class="card">
            <div class="card-body">
              <h4 class="card-title">Assign Roles to Users</h4>
              <div class="row mb-3">
                <div class="col-md-4">
                  <input type="text" class="form-control" id="userSearch" placeholder="Search users by ID/name..." onkeyup="loadUsers()">
                </div>
              </div>
              <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                <table class="table table-hover">
                  <thead>
                    <tr><th>ID</th><th>Username</th><th>Name</th><th>Unique ID</th><th>Country</th><th>Assigned Roles</th><th>Action</th></tr>
                  </thead>
                  <tbody id="usersTable"></tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
      </div>

<!-- Assign Modal -->
<div class="modal fade" id="assignModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title">Assign Role</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <input type="hidden" id="assignUserId">
        <p>Assign role to User ID: <strong id="assignUserName"></strong></p>
        <div class="row mb-2">
          <div class="col-md-8"><select class="form-control" id="assignRoleSelect" onchange="updateRolePreview()"></select></div>
          <div class="col-md-4"><div id="assignRolePreview" class="text-center"></div></div>
        </div>
        <div class="row"><div class="col-4 text-center"><small class="text-muted">Frame</small><div id="rpFrame"></div></div><div class="col-4 text-center"><small class="text-muted">Badge</small><div id="rpBadge"></div></div><div class="col-4 text-center"><small class="text-muted">Tag</small><div id="rpTag"></div></div></div>
      </div>
      <div class="modal-footer">
        <button class="btn btn-success" onclick="assignRole()">Assign</button>
        <button class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
      </div>
    </div>
  </div>
</div>

<script>
var API = '/role_api.php';

var svgaPlayers = {};
function isSVGA(url) { return url && url.toLowerCase().endsWith('.svga'); }
function renderAsset(url, containerId, size) {
  var el = document.getElementById(containerId); if(!el) return;
  if(svgaPlayers[containerId]){svgaPlayers[containerId].stopAnimation();svgaPlayers[containerId]=null;}
  el.innerHTML='';
  if(!url)return;
  if(isSVGA(url)){
    var canvas=document.createElement('canvas');canvas.className='svga-canvas';canvas.width=size;canvas.height=size;el.appendChild(canvas);
    var player=new SVGA.Player(canvas);var parser=new SVGA.Parser(canvas);
    parser.load(url,function(v){player.setVideoItem(v);player.clearsAfterStop=false;player.loops=0;player.startAnimation();svgaPlayers[containerId]=player;});
  }else{
    var img=document.createElement('img');img.src=url;img.style.maxWidth=size+'px';img.style.maxHeight=size+'px';img.style.borderRadius='4px';el.appendChild(img);
  }
}
function renderAssetHTML(url,size){
  if(!url)return'-';
  if(isSVGA(url)){var id='svga_'+Math.random().toString(36).substr(2,9);setTimeout(function(){renderAsset(url,id,size||40);},100);return'<span id="'+id+'"></span>';}
  return'<img src="'+url+'" style="max-width:'+(size||40)+'px;max-height:'+(size||40)+'px;border-radius:4px">';
}

function loadRoles() {
  fetch(API + '?action=list').then(r => r.json()).then(d => {
    var html = '';
    (d.roles || []).forEach(function(r) {
      html += '<tr><td>' + r.name + '</td>' +
        '<td>' + renderAssetHTML(r.role_image_url || r.png_url,40) + '</td>' +
        '<td>' + renderAssetHTML(r.frame_url,40) + '</td>' +
        '<td>' + renderAssetHTML(r.badge_url,40) + '</td>' +
        '<td>' + renderAssetHTML(r.tag_url,40) + '</td>' +
        '<td><span class="badge badge-info">' + (r.assigned_users||0) + '</span></td>' +
        '<td><button class="btn btn-sm btn-warning mr-1" onclick="editRole('+r.id+')"><i class="mdi mdi-pencil"></i></button>' +
        '<button class="btn btn-sm btn-danger" onclick="deleteRole('+r.id+')"><i class="mdi mdi-delete"></i></button></td></tr>';
    });
    document.getElementById('rolesTable').innerHTML = html || '<tr><td colspan="7" class="text-center text-muted">No roles created yet</td></tr>';
    loadRoleDropdown();
  });
}

var roleData={};
function loadRoleDropdown(){
  fetch(API + '?action=list').then(r => r.json()).then(d => {
    var opts = '<option value="">Select Role</option>';
    (d.roles || []).forEach(function(r) { roleData[r.id]=r; opts += '<option value="'+r.id+'">'+r.name+'</option>'; });
    document.getElementById('assignRoleSelect').innerHTML = opts;
  });
}

function saveRole() {
  var name = document.getElementById('roleName').value.trim();
  if (!name) return alert('Please enter role name');
  var editId = document.getElementById('editRoleId').value;
  var fd = new FormData();
  fd.append('action', editId ? 'update' : 'create');
  fd.append('name', name);
  if (editId) fd.append('id', editId);
  ['png','frame','badge','tag'].forEach(function(t) {
    var f = document.getElementById(t+'Input').files[0];
    if (f) fd.append(t, f);
  });
  fetch(API, {method:'POST', body:fd}).then(r => r.json()).then(d => {
    alert(d.message);
    if (d.status === 'success') { resetForm(); loadRoles(); }
  });
}

function editRole(id) {
  fetch(API + '?action=get&id=' + id).then(r => r.json()).then(d => {
    var r = d.role;
    document.getElementById('editRoleId').value = r.id;
    document.getElementById('roleName').value = r.name;
    document.getElementById('formTitle').textContent = 'Edit Role';
    (r.assets || []).forEach(function(a) {
      renderAsset(a.asset_url, a.asset_type+'Preview', 80);
    });
    if (r.role_image_url) renderAsset(r.role_image_url, 'pngPreview', 80);
    window.scrollTo(0,0);
  });
}

function deleteRole(id) {
  if (!confirm('Delete this role? Users with this role will lose it.')) return;
  var fd = new FormData();
  fd.append('action', 'delete');
  fd.append('id', id);
  fetch(API, {method:'POST', body:fd}).then(r => r.json()).then(d => {
    alert(d.message);
    loadRoles();
    loadUsers();
  });
}

function roleRemoveButtons(u) {
  var html = '';
  (u.roles || []).forEach(function(r) {
    var rid = r.id || r.role_id;
    if (!rid) return;
    html += '<button class="btn btn-sm btn-outline-danger mr-1" onclick="unassignRole('+u.id+','+rid+',\''+String(r.name||'role').replace(/'/g, '')+'\')">Remove '+String(r.name||'role').replace(/</g,'')+'</button>';
  });
  return html;
}

function unassignRole(uid, rid, name) {
  if (!confirm('Remove "' + (name || 'role') + '" from user #' + uid + '?')) return;
  var fd = new FormData();
  fd.append('action', 'unassign');
  fd.append('user_id', uid);
  fd.append('role_id', rid);
  fetch(API, {method:'POST', body:fd}).then(r => r.json()).then(d => {
    alert(d.message || 'Role removed');
    loadRoles();
    loadUsers();
  });
}

function resetForm() {
  document.getElementById('editRoleId').value = '';
  document.getElementById('roleName').value = '';
  document.getElementById('formTitle').textContent = 'Create New Role';
  ['png','frame','badge','tag'].forEach(function(t) {
    document.getElementById(t+'Input').value = '';
    document.getElementById(t+'Preview').innerHTML = '';
  });
}

function loadUsers() {
  var search = document.getElementById('userSearch').value;
  fetch(API + '?action=users_list&search=' + encodeURIComponent(search)).then(r => r.json()).then(d => {
    var html = '';
    (d.users || []).forEach(function(u) {
      html += '<tr><td>'+u.id+'</td><td>'+(u.username||'-')+'</td><td>'+(u.name||'-')+'</td>' +
        '<td>'+(u.unique_user_id||'-')+'</td><td>'+(u.country||'-')+'</td>' +
        '<td><small>'+(u.assigned_roles||'-')+'</small></td>' +
        '<td class="text-nowrap"><button class="btn btn-sm btn-primary mr-1" onclick="openAssign('+u.id+',\''+String(u.username||u.name||u.id).replace(/'/g, '')+'\')">Assign</button>' +
        roleRemoveButtons(u) +
        '</td></tr>';
    });
    document.getElementById('usersTable').innerHTML = html || '<tr><td colspan="7" class="text-center text-muted">No users found</td></tr>';
  });
}

function openAssign(uid, name) {
  document.getElementById('assignUserId').value = uid;
  document.getElementById('assignUserName').textContent = name + ' (#'+uid+')';
  jQuery('#assignModal').modal('show');
}

function updateRolePreview(){
  var rid=document.getElementById('assignRoleSelect').value;
  if(!rid||!roleData[rid]){document.getElementById('rpFrame').innerHTML='';document.getElementById('rpBadge').innerHTML='';document.getElementById('rpTag').innerHTML='';return;}
  renderAsset(roleData[rid].frame_url,'rpFrame',50);
  renderAsset(roleData[rid].badge_url,'rpBadge',50);
  renderAsset(roleData[rid].tag_url,'rpTag',50);
}

function assignRole() {
  var uid = document.getElementById('assignUserId').value;
  var rid = document.getElementById('assignRoleSelect').value;
  if (!rid) return alert('Please select a role');
  var fd = new FormData();
  fd.append('action', 'assign');
  fd.append('user_id', uid);
  fd.append('role_id', rid);
  fetch(API, {method:'POST', body:fd}).then(r => r.json()).then(d => {
    alert(d.message);
    jQuery('#assignModal').modal('hide');
    loadUsers();
  });
}

['png','frame','badge','tag'].forEach(function(t) {
  document.getElementById(t+'Input').addEventListener('change', function() {
    var file = this.files[0];
    var infoEl = this.parentElement.querySelector('.file-upload-info');
    if (file) {
      infoEl.value = file.name;
      renderAsset(URL.createObjectURL(file), t+'Preview', 100);
    }
  });
});

loadRoles();
loadUsers();
</script>



<?php foot(); ?>