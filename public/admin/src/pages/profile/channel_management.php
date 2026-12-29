<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}

if (!check_access('channel_management')) {
    http_response_code(403);
    echo 'Access denied';
    exit();
}

head();
?>

<style>
  .channel-card {
    border: 1px solid rgba(0, 0, 0, 0.08);
    border-radius: 14px;
    padding: 16px;
    margin-bottom: 14px;
    background: #fff;
    transition: 0.2s ease;
  }
  .channel-card.active {
    border-color: #4b49ac;
    box-shadow: 0 12px 30px rgba(75, 73, 172, 0.12);
  }
  .channel-cover-thumb {
    width: 56px;
    height: 56px;
    border-radius: 14px;
    object-fit: cover;
    background: #f1f3f9;
  }
  .channel-messages,
  .channel-activity {
    max-height: 420px;
    overflow-y: auto;
  }
  .message-bubble {
    border-radius: 14px;
    padding: 12px 14px;
    margin-bottom: 12px;
    background: #f5f7ff;
  }
  .message-bubble strong {
    display: inline-block;
    margin-bottom: 4px;
  }
</style>

<div class="main-panel">
  <div class="content-wrapper">
    <div class="d-flex justify-content-between align-items-center mb-4">
      <div>
        <h3 class="mb-1">Channel Management</h3>
        <p class="text-muted mb-0">Create open channels, track joined users, and promote trusted members to channel admin.</p>
      </div>
      <button type="button" class="btn btn-outline-primary" id="refreshChannelsBtn">Refresh</button>
    </div>

    <div id="channelResponseMessage"></div>

    <div class="row">
      <div class="col-lg-4 grid-margin stretch-card">
        <div class="card">
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
              <h4 class="card-title mb-0" id="channelFormTitle">Create Channel</h4>
              <button type="button" class="btn btn-light btn-sm" id="resetChannelFormBtn">Reset</button>
            </div>

            <form id="channelForm" enctype="multipart/form-data">
              <input type="hidden" name="channel_id" id="channel_id" value="">

              <div class="form-group">
                <label>Channel Name</label>
                <input type="text" class="form-control" name="name" id="channel_name" placeholder="Enter channel name" required>
              </div>

              <div class="form-group">
                <label>Description</label>
                <textarea class="form-control" rows="4" name="description" id="channel_description" placeholder="What is this channel about?"></textarea>
              </div>

              <div class="form-group">
                <label>Status</label>
                <select class="form-control" name="is_active" id="channel_status">
                  <option value="1">Active</option>
                  <option value="0">Disabled</option>
                </select>
              </div>

              <div class="form-group">
                <label>Cover Image</label>
                <input type="file" class="form-control" name="cover_image" id="channel_cover" accept="image/*">
                <small class="text-muted">Optional. JPG, PNG, GIF, or WebP.</small>
              </div>

              <button type="submit" class="btn btn-primary text-white" id="saveChannelBtn">Save Channel</button>
            </form>
          </div>
        </div>
      </div>

      <div class="col-lg-8 grid-margin stretch-card">
        <div class="card">
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
              <h4 class="card-title mb-0">All Channels</h4>
              <span class="badge badge-info" id="channelCountBadge">0 channels</span>
            </div>
            <div id="channelList">
              <div class="text-center text-muted py-5">Loading channels...</div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="row">
      <div class="col-12 grid-margin stretch-card">
        <div class="card">
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
              <div>
                <h4 class="card-title mb-1" id="selectedChannelTitle">Select a channel</h4>
                <p class="text-muted mb-0" id="selectedChannelMeta">Recent messages, joined users, and activity will appear here.</p>
              </div>
            </div>

            <div id="channelDetailEmptyState" class="text-center text-muted py-5">
              Choose a channel from the list to manage members, review messages, and monitor activity.
            </div>

            <div id="channelDetailContent" style="display:none;">
              <div class="row mb-4">
                <div class="col-md-3 mb-3">
                  <div class="card card-body bg-light">
                    <small class="text-muted">Members</small>
                    <h3 class="mb-0" id="channelMembersCount">0</h3>
                  </div>
                </div>
                <div class="col-md-3 mb-3">
                  <div class="card card-body bg-light">
                    <small class="text-muted">Channel Admins</small>
                    <h3 class="mb-0" id="channelAdminsCount">0</h3>
                  </div>
                </div>
                <div class="col-md-3 mb-3">
                  <div class="card card-body bg-light">
                    <small class="text-muted">Messages</small>
                    <h3 class="mb-0" id="channelMessagesCount">0</h3>
                  </div>
                </div>
                <div class="col-md-3 mb-3">
                  <div class="card card-body bg-light">
                    <small class="text-muted">Status</small>
                    <h3 class="mb-0" id="channelStatusLabel">Active</h3>
                  </div>
                </div>
              </div>

              <div class="row">
                <div class="col-lg-5 mb-4">
                  <h5 class="mb-3">Joined Users</h5>
                  <div class="table-responsive">
                    <table class="table table-hover">
                      <thead>
                        <tr>
                          <th>User</th>
                          <th>Role</th>
                          <th>Joined</th>
                          <th>Action</th>
                        </tr>
                      </thead>
                      <tbody id="channelMembersTable">
                        <tr><td colspan="4" class="text-center text-muted">No members yet.</td></tr>
                      </tbody>
                    </table>
                  </div>
                </div>

                <div class="col-lg-4 mb-4">
                  <h5 class="mb-3">Recent Messages</h5>
                  <div class="channel-messages" id="channelMessagesList">
                    <div class="text-muted">No messages yet.</div>
                  </div>
                </div>

                <div class="col-lg-3 mb-4">
                  <h5 class="mb-3">Activity Feed</h5>
                  <div class="channel-activity" id="channelActivityList">
                    <div class="text-muted">No activity yet.</div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
const channelAdminApiUrl = window.location.origin + '/channel_admin_api.php';
let selectedChannelId = null;
let selectedChannelData = null;
let loadedChannels = [];

function escapeHtml(value) {
  return String(value || '').replace(/[&<>"']/g, function(char) {
    return ({
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#39;'
    })[char];
  });
}

function showChannelMessage(type, text) {
  $('#channelResponseMessage').html('<div class="alert alert-' + type + '">' + escapeHtml(text) + '</div>');
}

function formatDateTime(value) {
  if (!value) {
    return 'N/A';
  }

  const date = new Date(value.replace(' ', 'T'));
  if (Number.isNaN(date.getTime())) {
    return value;
  }

  return date.toLocaleString();
}

function resetChannelForm() {
  $('#channelForm')[0].reset();
  $('#channel_id').val('');
  $('#channelFormTitle').text('Create Channel');
  $('#saveChannelBtn').text('Save Channel');
}

function fillChannelForm(channel) {
  $('#channel_id').val(channel.id);
  $('#channel_name').val(channel.name || '');
  $('#channel_description').val(channel.description || '');
  $('#channel_status').val(String(channel.is_active));
  $('#channelFormTitle').text('Edit Channel');
  $('#saveChannelBtn').text('Update Channel');
}

function renderChannelList(channels) {
  loadedChannels = channels;
  $('#channelCountBadge').text(channels.length + ' channels');

  if (!channels.length) {
    $('#channelList').html('<div class="text-center text-muted py-5">No channels created yet.</div>');
    return;
  }

  let html = '';
  channels.forEach(function(channel) {
    const activeClass = selectedChannelId === Number(channel.id) ? 'active' : '';
    const statusBadge = Number(channel.is_active) === 1
      ? '<span class="badge badge-success">Active</span>'
      : '<span class="badge badge-secondary">Disabled</span>';
    const cover = channel.cover_image_url
      ? '<img src="' + escapeHtml(channel.cover_image_url) + '" class="channel-cover-thumb" alt="cover">'
      : '<div class="channel-cover-thumb d-flex align-items-center justify-content-center"><i class="mdi mdi-forum" style="font-size:24px;"></i></div>';

    html += `
      <div class="channel-card ${activeClass}">
        <div class="d-flex">
          <div class="mr-3">${cover}</div>
          <div class="flex-grow-1">
            <div class="d-flex justify-content-between align-items-start">
              <div>
                <h5 class="mb-1">${escapeHtml(channel.name)}</h5>
                <div class="mb-2">${statusBadge}</div>
              </div>
              <div class="text-right">
                <button type="button" class="btn btn-sm btn-outline-primary mb-1" onclick="selectChannel(${Number(channel.id)})">Open</button>
                <button type="button" class="btn btn-sm btn-outline-dark mb-1" onclick="editChannelFromList(${Number(channel.id)})">Edit</button>
                <button type="button" class="btn btn-sm btn-outline-warning" onclick="toggleChannelStatus(${Number(channel.id)}, ${Number(channel.is_active) === 1 ? 0 : 1})">
                  ${Number(channel.is_active) === 1 ? 'Disable' : 'Enable'}
                </button>
              </div>
            </div>
            <p class="text-muted mb-2">${escapeHtml(channel.description || 'No description')}</p>
            <div class="d-flex flex-wrap">
              <small class="mr-3"><strong>${Number(channel.member_count)}</strong> joined</small>
              <small class="mr-3"><strong>${Number(channel.channel_admin_count)}</strong> admins</small>
              <small class="mr-3"><strong>${Number(channel.message_count)}</strong> messages</small>
              <small><strong>Updated:</strong> ${escapeHtml(channel.updated_at || channel.created_at || '')}</small>
            </div>
          </div>
        </div>
      </div>
    `;
  });

  $('#channelList').html(html);
}

function renderChannelDashboard(channel) {
  selectedChannelData = channel;
  $('#channelDetailEmptyState').hide();
  $('#channelDetailContent').show();
  $('#selectedChannelTitle').text(channel.name || 'Channel');
  $('#selectedChannelMeta').text((channel.description || 'No description') + ' | Slug: ' + (channel.slug || ''));
  $('#channelMembersCount').text(Number(channel.member_count || 0));
  $('#channelAdminsCount').text(Number(channel.channel_admin_count || 0));
  $('#channelMessagesCount').text(Number(channel.message_count || 0));
  $('#channelStatusLabel').text(Number(channel.is_active) === 1 ? 'Active' : 'Disabled');

  const members = Array.isArray(channel.members) ? channel.members : [];
  if (!members.length) {
    $('#channelMembersTable').html('<tr><td colspan="4" class="text-center text-muted">No members yet.</td></tr>');
  } else {
    let membersHtml = '';
    members.forEach(function(member) {
      const nextRole = member.role === 'admin' ? 'member' : 'admin';
      const roleButton = member.role === 'admin' ? 'Remove Admin' : 'Make Admin';
      membersHtml += `
        <tr>
          <td>
            <strong>${escapeHtml(member.display_name || member.username || ('User #' + member.user_id))}</strong><br>
            <small class="text-muted">ID: ${Number(member.user_id)} | Sent: ${Number(member.sent_messages || 0)}</small>
          </td>
          <td><span class="badge badge-${member.role === 'admin' ? 'warning' : 'info'}">${escapeHtml(member.role)}</span></td>
          <td>
            <small>${escapeHtml(formatDateTime(member.joined_at))}</small><br>
            <small class="text-muted">Last seen: ${escapeHtml(formatDateTime(member.last_seen_at))}</small>
          </td>
          <td>
            <button type="button" class="btn btn-sm btn-outline-primary mb-1" onclick="updateMemberRole(${Number(channel.id)}, ${Number(member.user_id)}, '${nextRole}')">${roleButton}</button>
            <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeMember(${Number(channel.id)}, ${Number(member.user_id)})">Remove</button>
          </td>
        </tr>
      `;
    });
    $('#channelMembersTable').html(membersHtml);
  }

  const messages = Array.isArray(channel.messages) ? channel.messages : [];
  if (!messages.length) {
    $('#channelMessagesList').html('<div class="text-muted">No messages yet.</div>');
  } else {
    let messagesHtml = '';
    messages.forEach(function(message) {
      const body = message.message ? escapeHtml(message.message) : '[' + escapeHtml(message.message_type || 'text') + ']';
      const attachment = message.file_url ? `<div class="mt-2"><a href="${escapeHtml(message.file_url)}" target="_blank">Open attachment</a></div>` : '';
      messagesHtml += `
        <div class="message-bubble">
          <div class="d-flex justify-content-between align-items-start">
            <div>
              <strong>${escapeHtml(message.display_name || message.username || ('User #' + message.sender_id))}</strong>
              <div class="text-muted small">${escapeHtml(message.message_type || 'text')} | ${escapeHtml(formatDateTime(message.created_at))}</div>
            </div>
            <button type="button" class="btn btn-sm btn-outline-danger" onclick="deleteChannelMessage(${Number(channel.id)}, ${Number(message.id)})">Delete</button>
          </div>
          <div class="mt-2">${body}</div>
          ${attachment}
        </div>
      `;
    });
    $('#channelMessagesList').html(messagesHtml);
  }

  const activity = Array.isArray(channel.activity) ? channel.activity : [];
  if (!activity.length) {
    $('#channelActivityList').html('<div class="text-muted">No activity yet.</div>');
  } else {
    let activityHtml = '';
    activity.forEach(function(log) {
      const actor = log.actor_display_name || log.actor_username || log.actor_admin_username || 'System';
      const target = log.target_display_name || log.target_username || '';
      const details = log.details ? JSON.stringify(log.details) : '';
      activityHtml += `
        <div class="border rounded p-2 mb-2">
          <div><strong>${escapeHtml(actor)}</strong></div>
          <div class="small">${escapeHtml(log.action_type || 'activity')}</div>
          ${target ? '<div class="small text-muted">Target: ' + escapeHtml(target) + '</div>' : ''}
          <div class="small text-muted">${escapeHtml(formatDateTime(log.created_at))}</div>
          ${details ? '<div class="small mt-1 text-break">' + escapeHtml(details) + '</div>' : ''}
        </div>
      `;
    });
    $('#channelActivityList').html(activityHtml);
  }
}

function loadChannels(preferredChannelId, shouldSelect) {
  const autoSelect = shouldSelect !== false;
  $.ajax({
    url: channelAdminApiUrl,
    method: 'POST',
    dataType: 'json',
    data: { action: 'list_channels' },
    success: function(response) {
      if (response.status !== 'success') {
        showChannelMessage('danger', response.message || 'Failed to load channels.');
        return;
      }

      const channels = response.data && Array.isArray(response.data.channels) ? response.data.channels : [];
      renderChannelList(channels);

      const targetId = preferredChannelId || selectedChannelId;
      if (targetId && autoSelect) {
        const exists = channels.some(function(channel) {
          return Number(channel.id) === Number(targetId);
        });
        if (exists) {
          selectChannel(targetId);
        }
      }
    },
    error: function() {
      showChannelMessage('danger', 'Failed to load channels.');
    }
  });
}

function selectChannel(channelId) {
  selectedChannelId = Number(channelId);

  $.ajax({
    url: channelAdminApiUrl,
    method: 'POST',
    dataType: 'json',
    data: {
      action: 'get_channel_dashboard',
      channel_id: selectedChannelId
    },
    success: function(response) {
      if (response.status !== 'success' || !response.data || !response.data.channel) {
        showChannelMessage('danger', response.message || 'Failed to load channel details.');
        return;
      }

      renderChannelDashboard(response.data.channel);
      loadChannels(null, false);
    },
    error: function() {
      showChannelMessage('danger', 'Failed to load channel details.');
    }
  });
}

function submitChannelForm(event) {
  event.preventDefault();

  const form = document.getElementById('channelForm');
  const formData = new FormData(form);
  formData.append('action', $('#channel_id').val() ? 'update_channel' : 'create_channel');

  $.ajax({
    url: channelAdminApiUrl,
    method: 'POST',
    data: formData,
    processData: false,
    contentType: false,
    dataType: 'json',
    success: function(response) {
      if (response.status !== 'success') {
        showChannelMessage('danger', response.message || 'Failed to save channel.');
        return;
      }

      showChannelMessage('success', response.message || 'Channel saved successfully.');
      resetChannelForm();

      if (response.data && response.data.channel && response.data.channel.id) {
        selectedChannelId = Number(response.data.channel.id);
      }

      loadChannels(selectedChannelId, true);
    },
    error: function() {
      showChannelMessage('danger', 'Failed to save channel.');
    }
  });
}

function updateMemberRole(channelId, userId, role) {
  $.post(channelAdminApiUrl, {
    action: 'set_member_role',
    channel_id: channelId,
    user_id: userId,
    role: role
  }, function(response) {
    if (response.status !== 'success') {
      showChannelMessage('danger', response.message || 'Failed to update role.');
      return;
    }

    showChannelMessage('success', response.message || 'Role updated successfully.');
    selectChannel(channelId);
  }, 'json').fail(function() {
    showChannelMessage('danger', 'Failed to update role.');
  });
}

function removeMember(channelId, userId) {
  if (!confirm('Remove this user from the channel?')) {
    return;
  }

  $.post(channelAdminApiUrl, {
    action: 'remove_member',
    channel_id: channelId,
    user_id: userId
  }, function(response) {
    if (response.status !== 'success') {
      showChannelMessage('danger', response.message || 'Failed to remove member.');
      return;
    }

    showChannelMessage('success', response.message || 'Member removed successfully.');
    selectChannel(channelId);
  }, 'json').fail(function() {
    showChannelMessage('danger', 'Failed to remove member.');
  });
}

function toggleChannelStatus(channelId, nextStatus) {
  $.post(channelAdminApiUrl, {
    action: 'toggle_channel_status',
    channel_id: channelId,
    is_active: nextStatus
  }, function(response) {
    if (response.status !== 'success') {
      showChannelMessage('danger', response.message || 'Failed to update channel status.');
      return;
    }

    showChannelMessage('success', response.message || 'Channel status updated successfully.');
    loadChannels(channelId, true);
  }, 'json').fail(function() {
    showChannelMessage('danger', 'Failed to update channel status.');
  });
}

function deleteChannelMessage(channelId, messageId) {
  if (!confirm('Delete this message from the channel?')) {
    return;
  }

  $.post(channelAdminApiUrl, {
    action: 'delete_message',
    channel_id: channelId,
    message_id: messageId
  }, function(response) {
    if (response.status !== 'success') {
      showChannelMessage('danger', response.message || 'Failed to delete message.');
      return;
    }

    showChannelMessage('success', response.message || 'Message deleted successfully.');
    selectChannel(channelId);
  }, 'json').fail(function() {
    showChannelMessage('danger', 'Failed to delete message.');
  });
}

function editChannelFromList(channelId) {
  const channel = loadedChannels.find(function(item) {
    return Number(item.id) === Number(channelId);
  });
  if (!channel) {
    return;
  }

  fillChannelForm(channel);
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

window.selectChannel = selectChannel;
window.updateMemberRole = updateMemberRole;
window.removeMember = removeMember;
window.toggleChannelStatus = toggleChannelStatus;
window.deleteChannelMessage = deleteChannelMessage;
window.editChannelFromList = editChannelFromList;

$(document).ready(function() {
  $('#channelForm').on('submit', submitChannelForm);
  $('#refreshChannelsBtn').on('click', function() {
    loadChannels(selectedChannelId, false);
  });
  $('#resetChannelFormBtn').on('click', resetChannelForm);
  loadChannels(null, true);
});
</script>

<?php
foot();
?>
