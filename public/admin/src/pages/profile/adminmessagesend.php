<?php
session_start();

include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}

$admin_id = intval($_SESSION['user_id']);
$admin_username = 'Admin';
$stmt = $conn->prepare("SELECT username FROM admins WHERE id = ?");
if ($stmt) {
    $stmt->bind_param("i", $admin_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row && !empty($row['username'])) {
        $admin_username = $row['username'];
    }
}

head();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Admin Messages</title>
  <style>
    .message-card{border:1px solid #e0e0e0;border-radius:8px;margin-bottom:15px}
    .message-header{background:#f8f9fa;padding:12px 15px;border-bottom:1px solid #e0e0e0;border-radius:8px 8px 0 0}
    .message-body{padding:15px}
    .message-stats{background:#f1f8ff;padding:10px 15px;border-top:1px solid #e0e0e0;border-radius:0 0 8px 8px;font-size:.9em}
    .badge-system{background:#007bff;color:#fff;padding:4px 8px;border-radius:4px;font-size:.8em}
    .badge-event{background:#28a745;color:#fff;padding:4px 8px;border-radius:4px;font-size:.8em}
    .badge-application{background:#6f42c1;color:#fff;padding:4px 8px;border-radius:4px;font-size:.8em}
    .alert{padding:12px 15px;border-radius:6px;margin-bottom:15px}
    .alert-success{background:#d4edda;border:1px solid #c3e6cb;color:#155724}
    .alert-error,.alert-danger{background:#f8d7da;border:1px solid #f5c6cb;color:#721c24}
    .alert-info{background:#d1ecf1;border:1px solid #bee5eb;color:#0c5460}
    .form-section{background:#f8f9fa;padding:20px;border-radius:8px;margin-bottom:25px}
    .loading-spinner{display:inline-block;width:20px;height:20px;border:2px solid #f3f3f3;border-top:2px solid #3498db;border-radius:50%;animation:spin 1s linear infinite}
    @keyframes spin{0%{transform:rotate(0)}100%{transform:rotate(360deg)}}
  </style>
</head>
<body>
<div class="container-fluid">
  <div class="row">
    <div class="col-12">
      <h1 class="mb-4">Admin Message System</h1>
      <p class="text-muted mb-3">Logged in as: <strong><?php echo htmlspecialchars($admin_username); ?></strong></p>
      <div id="messageAlerts"></div>

      <div class="card form-section">
        <div class="card-body">
          <h3 class="card-title mb-4">Send New Message</h3>
          <form id="sendMessageForm" enctype="multipart/form-data">
            <div class="row">
              <div class="col-md-6 mb-3">
                <label class="form-label">Message Type *</label>
                <select name="message_type" class="form-control" required>
                  <option value="">Select Type</option>
                  <option value="system">System Message</option>
                  <option value="event">Event Announcement</option>
                  <option value="application">Application Update</option>
                </select>
              </div>
              <div class="col-md-6 mb-3">
                <label class="form-label">Target Audience *</label>
                <select name="is_global" id="is_global" class="form-control" required onchange="toggleCountrySelection()">
                  <option value="1">All Users (Global)</option>
                  <option value="0">Specific Country</option>
                </select>
              </div>
            </div>
            <div class="row">
              <div class="col-md-6 mb-3" id="countrySelection" style="display:none;">
                <label class="form-label">Select Country *</label>
                <select name="country" id="countrySelect" class="form-control">
                  <option value="">Select Country</option>
                </select>
              </div>
              <div class="col-md-6 mb-3">
                <label class="form-label">Title *</label>
                <input type="text" name="title" class="form-control" placeholder="Enter message title" required>
              </div>
            </div>
            <div class="mb-3">
              <label class="form-label">Content *</label>
              <textarea name="content" class="form-control" rows="4" placeholder="Enter your message content..." required></textarea>
            </div>
            <div class="mb-3">
              <label class="form-label">Image (Optional - for System/Event messages)</label>
              <input type="file" name="image" class="form-control" accept="image/*">
              <div class="form-text">JPG, PNG, GIF. Max 2MB</div>
            </div>
            <div class="d-flex gap-2">
              <button type="submit" class="btn btn-primary"><i class="fas fa-paper-plane"></i> Send Message</button>
              <button type="button" class="btn btn-secondary" onclick="clearForm()"><i class="fas fa-times"></i> Clear</button>
            </div>
          </form>
        </div>
      </div>

      <div class="card">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-center mb-4">
            <h3 class="card-title mb-0">Message History</h3>
            <button class="btn btn-outline-primary btn-sm" onclick="loadMessageHistory()"><i class="fas fa-sync-alt"></i> Refresh</button>
          </div>
          <div id="messageHistory">
            <div class="text-center"><div class="loading-spinner"></div><p>Loading messages...</p></div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
(function () {
  const API_BASE = (function () {
    const cfg = window.ADMIN_APP_CONFIG || {};
    let base = (cfg.apiBaseUrl || window.location.origin || '').replace(/\/$/, '');
    const host = (window.location.hostname || '').toLowerCase();
    // Admin sometimes opens on swanstarvoice.online; message APIs live on swanstarvoice.online
    if (host.includes('sukoonstarlive') || !base) {
      base = 'https://swanstarvoice.online';
    }
    return base;
  })();

  function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text == null ? '' : String(text);
    return div.innerHTML;
  }
  function capitalizeFirst(string) {
    if (!string) return '';
    string = String(string);
    return string.charAt(0).toUpperCase() + string.slice(1);
  }
  function formatDate(dateString) {
    const date = new Date(dateString);
    if (isNaN(date.getTime())) return dateString || '';
    return date.toLocaleString();
  }
  function showAlert(message, type) {
    const alertsDiv = document.getElementById('messageAlerts');
    const alertDiv = document.createElement('div');
    alertDiv.className = 'alert alert-' + (type || 'success');
    alertDiv.innerHTML = message;
    alertsDiv.prepend(alertDiv);
    setTimeout(() => alertDiv.remove(), 6000);
  }
  window.toggleCountrySelection = function () {
    const isGlobal = document.getElementById('is_global').value;
    const countrySelection = document.getElementById('countrySelection');
    const countrySelect = document.getElementById('countrySelect');
    if (isGlobal === '0') {
      countrySelection.style.display = 'block';
      countrySelect.required = true;
      loadCountries();
    } else {
      countrySelection.style.display = 'none';
      countrySelect.required = false;
    }
  };
  window.clearForm = function () {
    document.getElementById('sendMessageForm').reset();
    toggleCountrySelection();
  };
  async function loadCountries() {
    try {
      const response = await fetch(API_BASE + '/admin_message_history.php?action=get_countries');
      const result = await response.json();
      const countrySelect = document.getElementById('countrySelect');
      countrySelect.innerHTML = '<option value="">Select Country</option>';
      if (result.status === 'success' && result.data && result.data.countries) {
        result.data.countries.forEach(country => {
          const option = document.createElement('option');
          option.value = country;
          option.textContent = country;
          countrySelect.appendChild(option);
        });
      }
    } catch (e) {
      console.error('loadCountries', e);
    }
  }
  window.deleteMessage = async function (messageId) {
    if (!confirm('Delete this message?')) return;
    try {
      const formData = new FormData();
      formData.append('action', 'delete');
      formData.append('message_id', messageId);
      const response = await fetch(API_BASE + '/Admin_Message_API.php', { method: 'POST', body: formData });
      const result = await response.json();
      if (result.status === 'success') {
        showAlert('✅ Message deleted successfully', 'success');
        loadMessageHistory();
      } else {
        showAlert('❌ ' + (result.message || 'Delete failed'), 'error');
      }
    } catch (e) {
      showAlert('❌ ' + e.message, 'error');
    }
  };
  window.loadMessageHistory = async function () {
    const box = document.getElementById('messageHistory');
    box.innerHTML = '<div class="text-center"><div class="loading-spinner"></div><p>Loading messages...</p></div>';
    try {
      const response = await fetch(API_BASE + '/admin_message_history.php?action=get_all');
      const result = await response.json();
      if (result.status !== 'success') {
        box.innerHTML = '<div class="alert alert-error">Failed: ' + escapeHtml(result.message || 'Unknown error') + '</div>';
        return;
      }
      const messages = (result.data && result.data.messages) ? result.data.messages : [];
      if (!messages.length) {
        box.innerHTML = '<div class="alert alert-info">No messages sent yet.</div>';
        return;
      }
      let html = '';
      messages.forEach(message => {
        const total = Number(message.total_recipients || 0);
        const read = Number(message.read_count || 0);
        const pct = total > 0 ? Math.round((read / total) * 100) : 0;
        const body = message.content || message.message || '';
        const type = message.message_type || 'system';
        html += `
          <div class="message-card">
            <div class="message-header d-flex justify-content-between align-items-center">
              <div>
                <strong>${escapeHtml(message.title)}</strong>
                <span class="badge-${escapeHtml(type)} ms-2">${escapeHtml(capitalizeFirst(type))}</span>
              </div>
              <small class="text-muted">${escapeHtml(formatDate(message.created_at))}</small>
            </div>
            <div class="message-body">
              <p class="mb-2">${escapeHtml(body).replace(/\\n/g, '<br>')}</p>
              ${message.image_path ? `<div class="mt-2"><img src="${escapeHtml(message.image_path)}" alt="" style="max-width:200px;max-height:150px" class="img-thumbnail"></div>` : ''}
              <div class="mt-2"><small class="text-muted"><strong>Target:</strong> ${message.is_global == 1 || message.is_global === '1' ? 'All Users' : escapeHtml(message.country || 'Country')}</small></div>
            </div>
            <div class="message-stats d-flex justify-content-between align-items-center">
              <span><strong>Recipients:</strong> ${total}</span>
              <span><strong>Read:</strong> ${read} (${pct}%)</span>
              <button class="btn btn-sm btn-outline-danger" onclick="deleteMessage(${Number(message.id)})"><i class="fas fa-trash"></i> Delete</button>
            </div>
          </div>`;
      });
      box.innerHTML = html;
    } catch (e) {
      console.error(e);
      box.innerHTML = '<div class="alert alert-error">Network error: ' + escapeHtml(e.message) + '</div>';
    }
  };

  document.getElementById('sendMessageForm').addEventListener('submit', async function (e) {
    e.preventDefault();
    const formData = new FormData(this);
    formData.append('action', 'send');
    if (formData.get('is_global') === '1') {
      formData.set('country', 'global');
    }
    const submitBtn = this.querySelector('button[type="submit"]');
    const original = submitBtn.innerHTML;
    try {
      submitBtn.innerHTML = '<div class="loading-spinner"></div> Sending...';
      submitBtn.disabled = true;
      const response = await fetch(API_BASE + '/Admin_Message_API.php', { method: 'POST', body: formData });
      const text = await response.text();
      let result;
      try { result = JSON.parse(text); }
      catch (_) { throw new Error('Invalid server response: ' + text.slice(0, 180)); }
      if (result.status === 'success') {
        showAlert('✅ ' + result.message, 'success');
        this.reset();
        toggleCountrySelection();
        loadMessageHistory();
      } else {
        showAlert('❌ ' + (result.message || 'Send failed'), 'error');
      }
    } catch (err) {
      showAlert('❌ ' + err.message, 'error');
    } finally {
      submitBtn.innerHTML = original;
      submitBtn.disabled = false;
    }
  });

  document.addEventListener('DOMContentLoaded', function () {
    toggleCountrySelection();
    loadMessageHistory();
  });
  // also run now in case DOMContentLoaded already fired
  if (document.readyState !== 'loading') {
    toggleCountrySelection();
    loadMessageHistory();
  }
})();
</script>
</body>
</html>
<?php
foot();
?>
