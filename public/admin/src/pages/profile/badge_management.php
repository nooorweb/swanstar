<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
head();
?>

<script src="https://cdn.jsdelivr.net/npm/svgaplayerweb@2.3.1/build/svga.min.js"></script>
<style>
.svga-canvas { max-width:60px; max-height:60px; border-radius:4px; display:inline-block; vertical-align:middle; }
.svga-preview { max-width:120px; max-height:120px; }
.svga-container { display:inline-block; position:relative; cursor:pointer; }
.svga-container:hover .svga-overlay { opacity:1; }
.svga-overlay { position:absolute; inset:0; background:rgba(0,0,0,0.5); display:flex; align-items:center; justify-content:center; opacity:0; transition:opacity 0.2s; border-radius:4px; }
</style>

<div class="row">
        <div class="col-12">
          <h2 class="mb-4"><i class="mdi mdi-medal menu-icon"></i> Badge Management</h2>
        </div>
      </div>

      <div class="row">
        <div class="col-lg-5 grid-margin stretch-card">
          <div class="card">
            <div class="card-body">
              <h4 class="card-title" id="formTitle">Create New Badge</h4>
              <input type="hidden" id="editBadgeId" value="">
              <div class="form-group">
                <label>Badge Name <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="badgeName" placeholder="e.g. Top Fan, VIP">
              </div>
              <div class="form-group">
                <label>Badge Asset (SVGA/PNG/JPEG/GIF)</label>
                <input type="file" id="badgeInput" accept="image/*,.svga" style="display:none">
                <div class="input-group col-xs-12">
                  <input type="text" class="form-control file-upload-info" disabled placeholder="Upload SVGA/PNG/JPEG badge">
                  <span class="input-group-append">
                    <button class="file-upload-browse btn btn-primary" onclick="document.getElementById('badgeInput').click()">Upload</button>
                  </span>
                </div>
                <div id="badgePreview" class="mt-2"></div>
              </div>
              <button class="btn btn-success mr-2" onclick="saveBadge()">Save Badge</button>
              <button class="btn btn-light" onclick="resetForm()">Cancel</button>
            </div>
          </div>
        </div>

        <div class="col-lg-7 grid-margin stretch-card">
          <div class="card">
            <div class="card-body">
              <h4 class="card-title">All Badges</h4>
              <div class="table-responsive">
                <table class="table table-hover">
                  <thead><tr><th>Badge</th><th>Name</th><th>Users</th><th>Action</th></tr></thead>
                  <tbody id="badgesTable"></tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="row">
        <div class="col-12 grid-margin stretch-card">
          <div class="card">
            <div class="card-body">
              <h4 class="card-title">Assign Badges to Users</h4>
              <div class="row mb-3"><div class="col-md-4"><input type="text" class="form-control" id="userSearch" placeholder="Search users..." onkeyup="loadUsers()"></div></div>
              <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                <table class="table table-hover">
                  <thead><tr><th>ID</th><th>Username</th><th>Name</th><th>Unique ID</th><th>Country</th><th>Assigned Badges</th><th>Action</th></tr></thead>
                  <tbody id="usersTable"></tbody>
                </table>
              </div>
            </div>
          </div>
        </div>
      </div>

<div class="modal fade" id="assignModal" tabindex="-1">
  <div class="modal-dialog"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title">Assign Badge</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body">
      <input type="hidden" id="assignUserId"><p>Assign badge to User: <strong id="assignUserName"></strong></p>
      <div class="row">
        <div class="col-md-8"><select class="form-control" id="assignBadgeSelect" onchange="updateBadgePreview()"></select></div>
        <div class="col-md-4"><div id="assignBadgePreview" class="text-center"></div></div>
      </div>
    </div>
    <div class="modal-footer">
      <button class="btn btn-success" onclick="assignBadge()">Assign</button>
      <button class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
    </div>
  </div></div>
</div>

<script>
var API = '/badge_api.php';
var svgaPlayers = {}; // track active SVGA players

function isSVGA(url) { return url && url.toLowerCase().endsWith('.svga'); }

function renderAsset(url, containerId, size) {
  size = size || 40;
  var el = document.getElementById(containerId);
  if (!el) return;
  
  // Stop existing player
  if (svgaPlayers[containerId]) {
    svgaPlayers[containerId].stopAnimation();
    svgaPlayers[containerId] = null;
  }
  el.innerHTML = '';
  
  if (!url) return;
  
  if (isSVGA(url)) {
    var canvas = document.createElement('canvas');
    canvas.className = 'svga-canvas';
    canvas.width = size; canvas.height = size;
    el.appendChild(canvas);
    
    var player = new SVGA.Player(canvas);
    var parser = new SVGA.Parser(canvas);
    parser.load(url, function(videoItem) {
      player.setVideoItem(videoItem);
      player.clearsAfterStop = false;
      player.loops = 0; // infinite
      player.startAnimation();
      svgaPlayers[containerId] = player;
    });
  } else {
    var img = document.createElement('img');
    img.src = url; img.style.maxWidth = size+'px'; img.style.maxHeight = size+'px';
    img.style.borderRadius = '4px';
    el.appendChild(img);
  }
}

function renderAssetHTML(url, size) {
  size = size || 40;
  if (!url) return '-';
  if (isSVGA(url)) {
    var id = 'svga_' + Math.random().toString(36).substr(2,9);
    setTimeout(function() { renderAsset(url, id, size); }, 100);
    return '<span id="'+id+'" class="svga-container"></span>';
  }
  return '<img src="'+url+'" style="max-width:'+size+'px;max-height:'+size+'px;border-radius:4px">';
}

function loadBadges() {
  fetch(API+'?action=list').then(r=>r.json()).then(d=>{
    var h='';
    (d.badges||[]).forEach(function(b){
      h+='<tr><td>'+renderAssetHTML(b.badge_url,50)+'</td><td>'+b.name+'</td><td><span class="badge badge-info">'+(b.assigned_users||0)+'</span></td><td><button class="btn btn-sm btn-warning mr-1" onclick="editBadge('+b.id+')"><i class="mdi mdi-pencil"></i></button><button class="btn btn-sm btn-danger" onclick="deleteBadge('+b.id+')"><i class="mdi mdi-delete"></i></button></td></tr>';
    });
    document.getElementById('badgesTable').innerHTML=h||'<tr><td colspan="4" class="text-center text-muted">No badges yet</td></tr>';
    loadBadgeDropdown();
  });
}

var badgeData={};
function loadBadgeDropdown(){
  fetch(API+'?action=list').then(r=>r.json()).then(d=>{
    var o='<option value="">Select Badge</option>';
    (d.badges||[]).forEach(function(b){o+='<option value="'+b.id+'">'+b.name+'</option>';});
    document.getElementById('assignBadgeSelect').innerHTML=o;
  });
}

function saveBadge() {
  var n=document.getElementById('badgeName').value.trim();
  if(!n)return alert('Enter badge name');
  var eid=document.getElementById('editBadgeId').value;
  var fd=new FormData();
  fd.append('action',eid?'update':'create');
  fd.append('name',n);
  if(eid)fd.append('id',eid);
  var f=document.getElementById('badgeInput').files[0];
  if(f)fd.append('badge',f);
  fetch(API,{method:'POST',body:fd}).then(r=>r.json()).then(d=>{
    alert(d.message);
    if(d.status==='success'){resetForm();loadBadges();}
  });
}

function editBadge(id) {
  fetch(API+'?action=get&id='+id).then(r=>r.json()).then(d=>{
    var b=d.badge;
    document.getElementById('editBadgeId').value=b.id;
    document.getElementById('badgeName').value=b.name;
    document.getElementById('formTitle').textContent='Edit Badge';
    if(b.badge_url) renderAsset(b.badge_url, 'badgePreview', 100);
    window.scrollTo(0,0);
  });
}

function deleteBadge(id){if(!confirm('Delete?'))return;var fd=new FormData();fd.append('action','delete');fd.append('id',id);fetch(API,{method:'POST',body:fd}).then(r=>r.json()).then(d=>{alert(d.message);loadBadges();});}
function resetForm(){
  document.getElementById('editBadgeId').value='';document.getElementById('badgeName').value='';
  document.getElementById('formTitle').textContent='Create New Badge';
  document.getElementById('badgeInput').value='';
  if(svgaPlayers['badgePreview']){svgaPlayers['badgePreview'].stopAnimation();svgaPlayers['badgePreview']=null;}
  document.getElementById('badgePreview').innerHTML='';
}

function loadUsers(){
  var s=document.getElementById('userSearch').value;
  fetch(API+'?action=users_list&search='+encodeURIComponent(s)).then(r=>r.json()).then(d=>{
    var h='';
    (d.users||[]).forEach(function(u){h+='<tr><td>'+u.id+'</td><td>'+(u.username||'-')+'</td><td>'+(u.name||'-')+'</td><td>'+(u.unique_user_id||'-')+'</td><td>'+(u.country||'-')+'</td><td><small>'+(u.assigned_badges||'-')+'</small></td><td><button class="btn btn-sm btn-primary" onclick="openAssign('+u.id+',\''+(u.username||u.name||u.id)+'\')">Assign</button></td></tr>';});
    document.getElementById('usersTable').innerHTML=h||'<tr><td colspan="7" class="text-center text-muted">No users</td></tr>';
  });
}

function openAssign(uid,name){document.getElementById('assignUserId').value=uid;document.getElementById('assignUserName').textContent=name+' (#'+uid+')';jQuery('#assignModal').modal('show');}
function updateBadgePreview(){
  var bid=document.getElementById('assignBadgeSelect').value;
  var el=document.getElementById('assignBadgePreview');
  if(!bid||!badgeData[bid]){el.innerHTML='';return;}
  renderAsset(badgeData[bid].badge_url,'assignBadgePreview',80);
}

function assignBadge(){
  var uid=document.getElementById('assignUserId').value;
  var bid=document.getElementById('assignBadgeSelect').value;
  if(!bid)return alert('Select a badge');
  var fd=new FormData();fd.append('action','assign');fd.append('user_id',uid);fd.append('badge_id',bid);
  fetch(API,{method:'POST',body:fd}).then(r=>r.json()).then(d=>{alert(d.message);jQuery('#assignModal').modal('hide');loadUsers();});
}

document.getElementById('badgeInput').addEventListener('change',function(){
  var f=this.files[0];
  if(f){
    this.parentElement.querySelector('.file-upload-info').value=f.name;
    var url = URL.createObjectURL(f);
    renderAsset(url, 'badgePreview', 120);
  }
});

loadBadges();loadUsers();
</script>
<?php foot(); ?>
