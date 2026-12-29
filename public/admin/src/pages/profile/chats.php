<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

// Ensure logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}

head();
?>

<h1 class="mb-4">Chat Management</h1>

<div class="row">
    <!-- Conversations List -->
    <div class="col-md-4">
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="mdi mdi-message-text me-2"></i>Conversations</h5>
                <button class="btn btn-light btn-sm" id="refreshChats">
                    <i class="fas fa-sync-alt"></i> Refresh
                </button>
            </div>
            <div class="card-body p-0">
                <!-- Filters -->
                <div class="p-3 border-bottom">
                    <div class="mb-2">
                        <label class="form-label small">Filter by User ID</label>
                        <input type="number" class="form-control form-control-sm" id="userIdFilter" placeholder="User ID">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small">Start Date</label>
                        <input type="date" class="form-control form-control-sm" id="startDateFilter">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small">End Date</label>
                        <input type="date" class="form-control form-control-sm" id="endDateFilter">
                    </div>
                    <button class="btn btn-primary btn-sm w-100" id="applyFilters">
                        <i class="fas fa-filter me-1"></i> Apply
                    </button>
                </div>
                
                <!-- Summary -->
                <div class="p-3 bg-light border-bottom">
                    <div class="row text-center">
                        <div class="col-6">
                            <small class="text-muted d-block">Total Chats</small>
                            <strong id="totalChats">0</strong>
                        </div>
                        <div class="col-6">
                            <small class="text-muted d-block">Unread</small>
                            <strong id="totalUnread">0</strong>
                        </div>
                    </div>
                </div>
                
                <!-- Conversations List -->
                <div id="conversationsList" style="max-height: 600px; overflow-y: auto;">
                    <div class="text-center p-4">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-2">Loading conversations...</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Messages View -->
    <div class="col-md-8">
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-info text-white">
                <h5 class="mb-0"><i class="mdi mdi-chat me-2"></i>Messages</h5>
            </div>
            <div class="card-body">
                <div id="messagesView">
                    <div class="text-center p-5 text-muted">
                        <i class="mdi mdi-message-text-outline" style="font-size: 48px;"></i>
                        <p class="mt-3">Select a conversation to view messages</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
let allConversations = [];
let currentConversationId = null;

$(document).ready(function() {
    loadConversations();
    
    $('#refreshChats').click(function() {
        loadConversations();
    });
    
    $('#applyFilters').click(function() {
        loadConversations();
    });
});

function loadConversations() {
    const userId = $('#userIdFilter').val();
    const startDate = $('#startDateFilter').val();
    const endDate = $('#endDateFilter').val();
    
    let queryParams = {};
    if (userId) queryParams.user_id = userId;
    if (startDate) queryParams.start_date = startDate;
    if (endDate) queryParams.end_date = endDate;
    
    $('#conversationsList').html(`
        <div class="text-center p-4">
            <div class="spinner-border text-primary" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
            <p class="mt-2">Loading conversations...</p>
        </div>
    `);
    
    $.ajax({
        url: 'https://swanstarvoice.online/get_all_chats.php',
        method: 'GET',
        data: queryParams,
        dataType: 'json',
        success: function(response) {
            if (response.status === 'success') {
                allConversations = response.conversations || [];
                $('#totalChats').text(response.summary.total_conversations || 0);
                $('#totalUnread').text(response.summary.total_unread_messages || 0);
                displayConversations();
            } else {
                $('#conversationsList').html(`
                    <div class="alert alert-danger m-3">
                        <i class="mdi mdi-alert-circle me-2"></i>${response.message}
                    </div>
                `);
            }
        },
        error: function(xhr, status, error) {
            $('#conversationsList').html(`
                <div class="alert alert-danger m-3">
                    <i class="mdi mdi-alert-circle me-2"></i>Failed to load conversations
                </div>
            `);
        }
    });
}

function displayConversations() {
    if (allConversations.length === 0) {
        $('#conversationsList').html(`
            <div class="text-center p-4 text-muted">
                <i class="mdi mdi-message-text-outline" style="font-size: 32px;"></i>
                <p class="mt-2">No conversations found</p>
            </div>
        `);
        return;
    }
    
    let html = '';
    allConversations.forEach(function(conv) {
        const lastMessage = conv.last_message;
        const lastMessageText = lastMessage 
            ? (lastMessage.message_type === 'text' 
                ? (lastMessage.message ? escapeHtml(lastMessage.message.substring(0, 50)) : '[Media]')
                : `[${lastMessage.message_type}]`)
            : 'No messages yet';
        
        const unreadTotal = conv.unread_counts.user1_unread + conv.unread_counts.user2_unread;
        const isActive = currentConversationId === conv.conversation_id;
        
        html += `
            <div class="conversation-item p-3 border-bottom ${isActive ? 'bg-primary text-white' : ''}" 
                 onclick="loadMessages(${conv.conversation_id})" 
                 style="cursor: pointer; transition: all 0.2s;">
                <div class="d-flex justify-content-between align-items-start">
                    <div class="flex-grow-1">
                        <div class="d-flex align-items-center mb-1">
                            <strong>${conv.user1.username}</strong>
                            <span class="mx-1">↔</span>
                            <strong>${conv.user2.username}</strong>
                            ${unreadTotal > 0 ? `<span class="badge bg-danger ms-2">${unreadTotal}</span>` : ''}
                        </div>
                        <small class="text-muted d-block" style="font-size: 0.85em;">
                            ${lastMessageText}
                        </small>
                        <small class="text-muted d-block mt-1" style="font-size: 0.75em;">
                            ${formatDate(conv.last_message_at || conv.conversation_created_at)}
                        </small>
                    </div>
                </div>
            </div>
        `;
    });
    
    $('#conversationsList').html(html);
}

function loadMessages(conversationId) {
    currentConversationId = conversationId;
    displayConversations(); // Re-render to highlight active
    
    $('#messagesView').html(`
        <div class="text-center p-4">
            <div class="spinner-border text-primary" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
            <p class="mt-2">Loading messages...</p>
        </div>
    `);
    
    $.ajax({
        url: 'https://swanstarvoice.online/get_chat_messages_admin.php',
        method: 'GET',
        data: { conversation_id: conversationId },
        dataType: 'json',
        success: function(response) {
            if (response.status === 'success') {
                displayMessages(response.data);
            } else {
                $('#messagesView').html(`
                    <div class="alert alert-danger">
                        <i class="mdi mdi-alert-circle me-2"></i>${response.message}
                    </div>
                `);
            }
        },
        error: function(xhr, status, error) {
            $('#messagesView').html(`
                <div class="alert alert-danger">
                    <i class="mdi mdi-alert-circle me-2"></i>Failed to load messages
                </div>
            `);
        }
    });
}

function displayMessages(data) {
    const conversation = data.conversation;
    const messages = data.messages;
    
    let html = `
        <div class="mb-3 p-3 bg-light rounded">
            <div class="row">
                <div class="col-md-6">
                    <strong>User 1:</strong> ${conversation.user1.username} (ID: ${conversation.user1.user_id})<br>
                    <small class="text-muted">${conversation.user1.email}</small>
                </div>
                <div class="col-md-6">
                    <strong>User 2:</strong> ${conversation.user2.username} (ID: ${conversation.user2.user_id})<br>
                    <small class="text-muted">${conversation.user2.email}</small>
                </div>
            </div>
            <div class="mt-2">
                <small class="text-muted">Total Messages: ${data.pagination.total}</small>
            </div>
        </div>
        
        <div id="messagesContainer" style="max-height: 500px; overflow-y: auto; border: 1px solid #dee2e6; border-radius: 5px; padding: 15px;">
    `;
    
    if (messages.length === 0) {
        html += `
            <div class="text-center p-4 text-muted">
                <i class="mdi mdi-message-text-outline" style="font-size: 32px;"></i>
                <p class="mt-2">No messages in this conversation</p>
            </div>
        `;
    } else {
        messages.forEach(function(msg) {
            const isUser1 = msg.sender_id === conversation.user1.user_id;
            const senderName = isUser1 ? conversation.user1.username : conversation.user2.username;
            const alignClass = isUser1 ? 'text-start' : 'text-end';
            const bgClass = isUser1 ? 'bg-primary text-white' : 'bg-light';
            
            let messageContent = '';
            if (msg.message_type === 'text') {
                messageContent = `<p class="mb-0">${escapeHtml(msg.message || '')}</p>`;
            } else if (msg.message_type === 'image') {
                messageContent = `
                    <div class="mb-2">
                        <img src="${msg.media_url}" alt="Image" class="img-fluid rounded" style="max-height: 200px;">
                    </div>
                `;
            } else if (msg.message_type === 'voice') {
                messageContent = `
                    <div class="mb-2">
                        <audio controls>
                            <source src="${msg.media_url}" type="audio/mpeg">
                        </audio>
                        <small class="d-block">Duration: ${msg.media_duration || 0}s</small>
                    </div>
                `;
            }
            
            html += `
                <div class="mb-3 ${alignClass}">
                    <div class="d-inline-block p-3 rounded ${bgClass}" style="max-width: 70%;">
                        <div class="d-flex justify-content-between align-items-start mb-1">
                            <strong>${senderName}</strong>
                            <small class="ms-2">${formatDate(msg.created_at)}</small>
                        </div>
                        ${messageContent}
                        <div class="mt-1">
                            <small>
                                ${msg.is_read ? '<i class="mdi mdi-check-all text-success"></i> Read' : '<i class="mdi mdi-check text-muted"></i> Sent'}
                            </small>
                        </div>
                    </div>
                </div>
            `;
        });
    }
    
    html += `</div>`;
    
    $('#messagesView').html(html);
    
    // Scroll to bottom
    const container = document.getElementById('messagesContainer');
    if (container) {
        container.scrollTop = container.scrollHeight;
    }
}

function formatDate(dateString) {
    if (!dateString) return 'N/A';
    const date = new Date(dateString);
    return date.toLocaleString();
}

function escapeHtml(text) {
    if (!text) return '';
    const map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    };
    return text.replace(/[&<>"']/g, function(m) { return map[m]; });
}
</script>

<style>
.conversation-item:hover {
    background-color: #f8f9fa !important;
}

.conversation-item.bg-primary:hover {
    background-color: #0056b3 !important;
}
</style>

<?php
foot();
?>
