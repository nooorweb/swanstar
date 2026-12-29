<?php
include_once __DIR__ . '/../../config.php';  
include_once __DIR__ . '/../../function.php';

head();
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>📱 Posts System WebSocket Demo</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
            color: #333;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            overflow: hidden;
        }

        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            text-align: center;
        }

        .header h1 {
            font-size: 2.5rem;
            margin-bottom: 10px;
        }

        .header p {
            opacity: 0.9;
            font-size: 1.1rem;
        }

        .status-bar {
            background: #f8f9fa;
            padding: 15px 30px;
            border-bottom: 2px solid #e9ecef;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
        }

        .connection-status {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .status-dot {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            display: inline-block;
        }

        .connected .status-dot {
            background: #28a745;
            animation: pulse 2s infinite;
        }

        .disconnected .status-dot {
            background: #dc3545;
        }

        @keyframes pulse {
            0% {
                opacity: 1;
            }

            50% {
                opacity: 0.5;
            }

            100% {
                opacity: 1;
            }
        }

        .main-content {
            display: grid;
            grid-template-columns: 300px 1fr;
            min-height: 700px;
        }

        .sidebar {
            background: #f8f9fa;
            padding: 20px;
            border-right: 2px solid #e9ecef;
        }

        .content {
            padding: 20px;
            background: white;
        }

        .section {
            margin-bottom: 30px;
            padding: 20px;
            border-radius: 10px;
            background: #f8f9fa;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }

        .section h3 {
            margin-bottom: 15px;
            color: #667eea;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .section h3 i {
            font-size: 1.2rem;
        }

        .input-group {
            margin-bottom: 15px;
        }

        .input-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: 500;
        }

        .input-group input,
        .input-group textarea,
        .input-group select {
            width: 100%;
            padding: 10px;
            border: 2px solid #dee2e6;
            border-radius: 5px;
            font-size: 14px;
            transition: border-color 0.3s;
        }

        .input-group input:focus,
        .input-group textarea:focus,
        .input-group select:focus {
            outline: none;
            border-color: #667eea;
        }

        .btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 600;
            transition: transform 0.2s, box-shadow 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            margin-top: 10px;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }

        .btn-secondary {
            background: #6c757d;
        }

        .btn-success {
            background: #28a745;
        }

        .btn-danger {
            background: #dc3545;
        }

        .post-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }

        .post-card {
            background: white;
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 3px 15px rgba(0, 0, 0, 0.1);
            transition: transform 0.3s;
        }

        .post-card:hover {
            transform: translateY(-5px);
        }

        .post-header {
            padding: 15px;
            border-bottom: 1px solid #e9ecef;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .post-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #667eea;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }

        .post-user-info {
            flex: 1;
        }

        .post-username {
            font-weight: 600;
            color: #333;
        }

        .post-date {
            font-size: 12px;
            color: #6c757d;
        }

        .post-content {
            padding: 15px;
        }

        .post-caption {
            margin-bottom: 15px;
            line-height: 1.5;
        }

        .post-media {
            width: 100%;
            height: 200px;
            background: linear-gradient(135deg, #667eea20 0%, #764ba220 100%);
            border-radius: 5px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #667eea;
            font-weight: bold;
            margin-bottom: 15px;
        }

        .post-stats {
            display: flex;
            gap: 20px;
            padding: 10px 15px;
            border-top: 1px solid #e9ecef;
            background: #f8f9fa;
        }

        .stat {
            display: flex;
            align-items: center;
            gap: 5px;
            cursor: pointer;
        }

        .stat.active {
            color: #dc3545;
        }

        .events-log {
            background: #1a1a1a;
            color: #00ff00;
            padding: 15px;
            border-radius: 5px;
            font-family: 'Courier New', monospace;
            font-size: 14px;
            height: 300px;
            overflow-y: auto;
            margin-top: 10px;
        }

        .event {
            padding: 5px 0;
            border-bottom: 1px solid #333;
        }

        .event-time {
            color: #999;
            margin-right: 10px;
        }

        .tab-buttons {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }

        .tab-button {
            padding: 10px 20px;
            background: #e9ecef;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 500;
            transition: background-color 0.3s;
        }

        .tab-button.active {
            background: #667eea;
            color: white;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        @media (max-width: 768px) {
            .main-content {
                grid-template-columns: 1fr;
            }

            .sidebar {
                border-right: none;
                border-bottom: 2px solid #e9ecef;
            }

            .post-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>

<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <h1><i class="fas fa-broadcast-tower"></i> Posts System WebSocket Demo</h1>
            <p>Real-time posts, likes, and comments with WebSocket</p>
            <p>Connected to: ws://localhost:8079</p>
        </div>

        <!-- Status Bar -->
        <div class="status-bar">
            <div class="connection-status disconnected">
                <span class="status-dot"></span>
                <span>Disconnected</span>
            </div>
            <div>
                <span id="online-users">0</span> users online
            </div>
            <div>
                <button class="btn btn-secondary" id="connect-btn">
                    <i class="fas fa-plug"></i> Connect to Server
                </button>
            </div>
        </div>

        <!-- Main Content -->
        <div class="main-content">
            <!-- Sidebar - Controls -->
            <div class="sidebar">
                <!-- User Connection -->
                <div class="section">
                    <h3><i class="fas fa-user"></i> User Connection</h3>
                    <div class="input-group">
                        <label for="user-id">User ID:</label>
                        <input type="number" id="user-id" value="1" placeholder="Enter User ID">
                    </div>
                    <button class="btn" id="connect-user-btn">
                        <i class="fas fa-sign-in-alt"></i> Connect as User
                    </button>
                </div>

                <!-- Create Post -->
                <div class="section">
                    <h3><i class="fas fa-plus-circle"></i> Create Post</h3>
                    <div class="input-group">
                        <label for="post-caption">Caption:</label>
                        <textarea id="post-caption" rows="3" placeholder="What's on your mind?"></textarea>
                    </div>
                    <div class="input-group">
                        <label for="post-media-type">Media Type:</label>
                        <select id="post-media-type">
                            <option value="text">Text Only</option>
                            <option value="image">Image</option>
                            <option value="video">Video</option>
                        </select>
                    </div>
                    <div class="input-group">
                        <label for="post-visibility">Visibility:</label>
                        <select id="post-visibility">
                            <option value="public">Public</option>
                            <option value="friends">Friends Only</option>
                            <option value="private">Private</option>
                        </select>
                    </div>
                    <button class="btn btn-success" id="create-post-btn">
                        <i class="fas fa-paper-plane"></i> Create Post
                    </button>
                </div>

                <!-- Search Posts -->
                <div class="section">
                    <h3><i class="fas fa-search"></i> Search Posts</h3>
                    <div class="input-group">
                        <label for="search-term">Search Term:</label>
                        <input type="text" id="search-term" placeholder="Enter search term">
                    </div>
                    <button class="btn" id="search-btn">
                        <i class="fas fa-search"></i> Search
                    </button>
                    <button class="btn" id="trending-btn">
                        <i class="fas fa-fire"></i> Trending Posts
                    </button>
                </div>
            </div>

            <!-- Content Area -->
            <div class="content">
                <!-- Tabs -->
                <div class="tab-buttons">
                    <button class="tab-button active" data-tab="feed">📰 Feed</button>
                    <button class="tab-button" data-tab="user-posts">👤 My Posts</button>
                    <button class="tab-button" data-tab="search-results">🔍 Search</button>
                    <button class="tab-button" data-tab="events">📡 Events Log</button>
                </div>

                <!-- Feed Tab -->
                <div class="tab-content active" id="feed">
                    <div class="section">
                        <h3><i class="fas fa-newspaper"></i> Live Feed</h3>
                        <button class="btn" id="refresh-feed-btn">
                            <i class="fas fa-sync-alt"></i> Refresh Feed
                        </button>
                        <div class="post-grid" id="feed-posts">
                            <!-- Posts will be loaded here -->
                        </div>
                    </div>
                </div>

                <!-- User Posts Tab -->
                <div class="tab-content" id="user-posts">
                    <div class="section">
                        <h3><i class="fas fa-user-circle"></i> My Posts</h3>
                        <div class="post-grid" id="user-posts-list">
                            <!-- User posts will be loaded here -->
                        </div>
                    </div>
                </div>

                <!-- Search Results Tab -->
                <div class="tab-content" id="search-results">
                    <div class="section">
                        <h3><i class="fas fa-search"></i> Search Results</h3>
                        <div class="post-grid" id="search-results-list">
                            <!-- Search results will be loaded here -->
                        </div>
                    </div>
                </div>

                <!-- Events Log Tab -->
                <div class="tab-content" id="events">
                    <div class="section">
                        <h3><i class="fas fa-history"></i> Real-time Events</h3>
                        <div class="events-log" id="events-log">
                            <!-- Events will be logged here -->
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>







    <script>
        class PostsWebSocketDemo {
            constructor() {
                console.log('🔧 PostsWebSocketDemo constructor called');
                this.socket = null;
                this.connected = false;
                this.userId = 1;
                this.currentFeed = [];
                this.currentUserPosts = [];
                this.currentSearchResults = [];
                this.events = [];

                console.log('🔧 Initializing event listeners');
                this.initializeEventListeners();
                this.logEvent('System', 'Demo initialized. Click "Connect to Server" to start.');
                console.log('✅ PostsWebSocketDemo initialized');
            }

            initializeEventListeners() {
                console.log('🔧 Setting up event listeners');

                // Server Connection
                const connectBtn = document.getElementById('connect-btn');
                connectBtn.addEventListener('click', () => {
                    console.log('🖱️ Connect button clicked');
                    this.toggleConnection();
                });

                // User Connection
                const connectUserBtn = document.getElementById('connect-user-btn');
                connectUserBtn.addEventListener('click', () => {
                    console.log('🖱️ Connect User button clicked');
                    this.connectUser();
                });

                // Create Post
                const createPostBtn = document.getElementById('create-post-btn');
                createPostBtn.addEventListener('click', () => {
                    console.log('🖱️ Create Post button clicked');
                    this.createPost();
                });

                // Refresh Feed
                const refreshBtn = document.getElementById('refresh-feed-btn');
                refreshBtn.addEventListener('click', () => {
                    console.log('🖱️ Refresh Feed button clicked');
                    this.getFeed();
                });

                // Search
                const searchBtn = document.getElementById('search-btn');
                searchBtn.addEventListener('click', () => {
                    console.log('🖱️ Search button clicked');
                    this.searchPosts();
                });

                const trendingBtn = document.getElementById('trending-btn');
                trendingBtn.addEventListener('click', () => {
                    console.log('🖱️ Trending Posts button clicked');
                    this.getTrendingPosts();
                });

                // Tabs
                document.querySelectorAll('.tab-button').forEach(btn => {
                    btn.addEventListener('click', (e) => {
                        const tab = e.target.dataset.tab;
                        console.log(`🖱️ Tab button clicked: ${tab}`);
                        this.switchTab(tab);
                    });
                });

                // Enter key for user ID
                const userIdInput = document.getElementById('user-id');
                userIdInput.addEventListener('keypress', (e) => {
                    if (e.key === 'Enter') {
                        console.log('⌨️ Enter pressed in user ID field');
                        this.connectUser();
                    }
                });

                console.log('✅ All event listeners initialized');
            }

            toggleConnection() {
                console.log(`🔄 toggleConnection called. Currently connected: ${this.connected}`);
                if (this.connected) {
                    this.disconnect();
                } else {
                    this.connect();
                }
            }

            connect() {
                console.log('🔌 Attempting to connect to WebSocket server');

                if (this.socket) {
                    console.log('⚠️ Existing socket found, closing it');
                    this.socket.close();
                }

                try {
                    const wsUrl = 'ws://swanstarvoice.online:8079';
                    console.log(`🌐 Creating WebSocket connection to: ${wsUrl}`);
                    this.socket = new WebSocket(wsUrl);

                    this.socket.onopen = () => {
                        console.log('✅ WebSocket connection opened successfully');
                        this.connected = true;
                        this.updateConnectionStatus();
                        this.logEvent('System', '✅ Connected to WebSocket server');

                        const connectBtn = document.getElementById('connect-btn');
                        connectBtn.innerHTML = '<i class="fas fa-plug"></i> Disconnect';
                        connectBtn.classList.remove('btn-secondary');
                        connectBtn.classList.add('btn-danger');

                        console.log('✅ Connection UI updated');
                    };

                    this.socket.onmessage = (event) => {
                        console.log('📨 WebSocket message received:', event.data);
                        try {
                            const data = JSON.parse(event.data);
                            console.log('📦 Parsed message data:', data);
                            this.handleMessage(data);
                        } catch (e) {
                            console.error('❌ Error parsing message:', e, 'Raw data:', event.data);
                        }
                    };

                    this.socket.onclose = (event) => {
                        console.log('🔌 WebSocket connection closed. Code:', event.code, 'Reason:', event.reason);
                        this.connected = false;
                        this.updateConnectionStatus();
                        this.logEvent('System', '❌ Disconnected from server');

                        const connectBtn = document.getElementById('connect-btn');
                        connectBtn.innerHTML = '<i class="fas fa-plug"></i> Connect to Server';
                        connectBtn.classList.remove('btn-danger');
                        connectBtn.classList.add('btn-secondary');

                        console.log('✅ Disconnection UI updated');
                    };

                    this.socket.onerror = (error) => {
                        console.error('❌ WebSocket error:', error);
                        this.logEvent('Error', 'WebSocket error: ' + error);
                    };

                } catch (error) {
                    console.error('❌ Error creating WebSocket connection:', error);
                    alert('Error connecting to WebSocket server. Make sure the server is running on port 8079.');
                    this.logEvent('Error', 'Failed to connect: ' + error);
                }
            }

            disconnect() {
                console.log('🔌 Disconnect method called');
                if (this.socket) {
                    console.log('🔌 Closing WebSocket connection');
                    this.socket.close();
                    this.socket = null;
                }
                this.connected = false;
                this.updateConnectionStatus();
            }

            connectUser() {
                const userIdInput = document.getElementById('user-id');
                const userId = userIdInput.value;
                console.log(`👤 connectUser called with userId: ${userId}`);

                if (!userId) {
                    console.warn('⚠️ No user ID provided');
                    alert('Please enter a User ID');
                    return;
                }

                if (!this.connected) {
                    console.warn('⚠️ Not connected to server');
                    alert('Please connect to server first');
                    return;
                }

                this.userId = parseInt(userId);
                console.log(`👤 Setting userId to: ${this.userId}`);
                this.logEvent('User', `Connecting as user ID: ${this.userId}`);

                this.getFeed();
                this.getUserPosts();
            }

            sendMessage(action, data = {}) {
                console.log(`📤 Preparing to send message. Action: ${action}, Data:`, data);

                if (!this.connected || !this.socket) {
                    console.warn('⚠️ Cannot send message: Not connected to server');
                    alert('Not connected to server');
                    return;
                }

                if (this.socket.readyState !== WebSocket.OPEN) {
                    console.warn(`⚠️ Socket not ready. State: ${this.socket.readyState}`);
                    alert('WebSocket connection is not open');
                    return;
                }

                const message = {
                    action: action,
                    user_id: this.userId,
                    ...data
                };

                console.log('📤 Sending message:', message);

                try {
                    this.socket.send(JSON.stringify(message));
                    console.log('✅ Message sent successfully');
                    this.logEvent('Sent', `${action}: ${JSON.stringify(data)}`);
                } catch (error) {
                    console.error('❌ Error sending message:', error);
                    this.logEvent('Error', `Failed to send ${action}: ${error}`);
                }
            }

            handleMessage(data) {
                console.log('📨 handleMessage called with data:', data);

                const status = data.status || 'unknown';
                const message = data.message || 'No message';
                const eventType = data.event || 'No event';

                console.log(`📊 Message details - Status: ${status}, Event: ${eventType}, Message: ${message}`);

                this.logEvent('Received', `Status: ${status}, Message: ${message}`);

                if (data.status === 'success') {
                    console.log('✅ Success response received');
                    const action = data.data?.action || '';
                    console.log(`Action in response: ${action}`);

                    switch (action) {
                        case 'get_feed':
                            console.log('📰 Feed data received. Posts:', data.data.posts?.length || 0);
                            this.currentFeed = data.data.posts || [];
                            this.renderPosts('feed-posts', this.currentFeed);
                            break;

                        case 'get_user_posts':
                            console.log('👤 User posts data received. Posts:', data.data.posts?.length || 0);
                            this.currentUserPosts = data.data.posts || [];
                            this.renderPosts('user-posts-list', this.currentUserPosts);
                            break;

                        case 'search_posts':
                            console.log('🔍 Search results received. Posts:', data.data.posts?.length || 0);
                            this.currentSearchResults = data.data.posts || [];
                            this.renderPosts('search-results-list', this.currentSearchResults);
                            this.switchTab('search-results');
                            break;

                        case 'get_trending_posts':
                            console.log('🔥 Trending posts received. Posts:', data.data.posts?.length || 0);
                            this.currentSearchResults = data.data.posts || [];
                            this.renderPosts('search-results-list', this.currentSearchResults);
                            this.switchTab('search-results');
                            break;

                        default:
                            console.log('📨 Generic success response:', data);
                    }

                    // Handle real-time events
                    if (data.event) {
                        console.log('⚡ Real-time event detected:', data.event);
                        this.handleRealTimeEvent(data);
                    }
                } else {
                    console.warn('⚠️ Non-success response received:', data);
                }
            }

            handleRealTimeEvent(data) {
                console.log('⚡ Handling real-time event:', data.event);
                const event = data.event;
                const eventData = data.data;

                console.log('Event data:', eventData);

                switch (event) {
                    case 'post:created':
                        console.log(`📝 New post created by user ${eventData.username}`);
                        this.logEvent('📝 New Post', `User ${eventData.username} created a post`);
                        this.currentFeed.unshift(eventData);
                        this.renderPosts('feed-posts', this.currentFeed);
                        break;

                    case 'post:liked':
                        console.log(`❤️ Post ${eventData.post_id} liked by user ${eventData.username}`);
                        this.logEvent('❤️ Like', `User ${eventData.username} liked post ${eventData.post_id}`);
                        this.updatePostLikeStatus(eventData.post_id, true, eventData.likes_count);
                        break;

                    case 'post:unliked':
                        console.log(`💔 Post ${eventData.post_id} unliked by user ${eventData.username}`);
                        this.logEvent('💔 Unlike', `User ${eventData.username} unliked post ${eventData.post_id}`);
                        this.updatePostLikeStatus(eventData.post_id, false, eventData.likes_count);
                        break;

                    case 'post:commented':
                        console.log(`💬 Post ${eventData.post_id} commented by user ${eventData.username}`);
                        this.logEvent('💬 Comment', `User ${eventData.username} commented on post ${eventData.post_id}`);
                        this.updatePostCommentCount(eventData.post_id, eventData.comments_count);
                        break;

                    case 'post:deleted':
                        console.log(`🗑️ Post ${eventData.post_id} deleted`);
                        this.logEvent('🗑️ Delete', `Post ${eventData.post_id} was deleted`);
                        this.removePost(eventData.post_id);
                        break;

                    default:
                        console.log(`⚡ Unknown event type: ${event}`);
                }
            }

            createPost() {
                console.log('📝 createPost method called');

                const caption = document.getElementById('post-caption').value;
                const mediaType = document.getElementById('post-media-type').value;
                const visibility = document.getElementById('post-visibility').value;

                console.log(`Post details - Caption: "${caption}", Media Type: ${mediaType}, Visibility: ${visibility}`);

                if (!caption.trim() && mediaType === 'text') {
                    console.warn('⚠️ No caption provided for text post');
                    alert('Please enter a caption for text posts');
                    return;
                }

                const postData = {
                    caption: caption,
                    media_type: mediaType,
                    visibility: visibility
                };

                // For demo, we'll simulate media URL
                if (mediaType !== 'text') {
                    postData.media_url = 'https://via.placeholder.com/600x400/667eea/ffffff?text=' +
                        encodeURIComponent(caption.substring(0, 20));
                    console.log('Generated media URL:', postData.media_url);
                }

                console.log('📤 Sending create_post with data:', postData);
                this.sendMessage('create_post', postData);

                // Clear form
                document.getElementById('post-caption').value = '';
                console.log('✅ Post form cleared');
            }

            getFeed() {
                console.log('📰 getFeed method called');
                this.sendMessage('get_feed', {
                    page: 1,
                    limit: 20
                });
            }

            getUserPosts() {
                console.log('👤 getUserPosts method called');
                this.sendMessage('get_user_posts', {
                    target_user_id: this.userId,
                    page: 1,
                    limit: 20
                });
            }

            searchPosts() {
                console.log('🔍 searchPosts method called');
                const term = document.getElementById('search-term').value;
                console.log(`Search term: "${term}"`);

                if (!term.trim()) {
                    console.warn('⚠️ Empty search term');
                    alert('Please enter a search term');
                    return;
                }

                this.sendMessage('search_posts', {
                    search_term: term,
                    page: 1,
                    limit: 20
                });
            }

            getTrendingPosts() {
                console.log('🔥 getTrendingPosts method called');
                this.sendMessage('get_trending_posts', {
                    limit: 10
                });
            }

            likePost(postId) {
                console.log(`❤️ likePost method called for post ${postId}`);
                this.sendMessage('like_post', {
                    post_id: postId
                });
            }

            unlikePost(postId) {
                console.log(`💔 unlikePost method called for post ${postId}`);
                this.sendMessage('unlike_post', {
                    post_id: postId
                });
            }

            renderPosts(containerId, posts) {
                console.log(`🎨 renderPosts called for container: ${containerId}`);
                console.log(`Number of posts to render: ${posts?.length || 0}`);

                const container = document.getElementById(containerId);
                if (!container) {
                    console.error(`❌ Container not found: ${containerId}`);
                    return;
                }

                if (!posts || posts.length === 0) {
                    console.log(`📭 No posts to render in ${containerId}`);
                    container.innerHTML = '<div style="text-align: center; padding: 40px; color: #6c757d;">No posts found</div>';
                    return;
                }

                console.log('🖼️ Rendering posts:', posts);
                container.innerHTML = '';

                posts.forEach((post, index) => {
                    console.log(`Rendering post ${index + 1}:`, post);
                    const postElement = this.createPostElement(post);
                    container.appendChild(postElement);
                });

                console.log(`✅ Rendered ${posts.length} posts in ${containerId}`);
            }

            createPostElement(post) {
                console.log('🔨 Creating post element for post:', post);

                const div = document.createElement('div');
                div.className = 'post-card';
                div.dataset.postId = post.id;

                const mediaContent = post.media_type !== 'text' ? `
                <div class="post-media">
                    <i class="fas fa-${post.media_type === 'image' ? 'image' : 'video'} fa-3x"></i>
                    <div style="margin-top: 10px;">${post.media_type.toUpperCase()}</div>
                </div>
            ` : '';

                const likeClass = post.is_liked ? 'active' : '';
                const likeIcon = post.is_liked ? 'fas fa-heart' : 'far fa-heart';

                div.innerHTML = `
                <div class="post-header">
                    <div class="post-avatar">${post.username?.charAt(0).toUpperCase() || 'U'}</div>
                    <div class="post-user-info">
                        <div class="post-username">${post.username || 'User'}</div>
                        <div class="post-date">${post.formatted_date || ''}</div>
                    </div>
                </div>
                <div class="post-content">
                    <div class="post-caption">${post.caption || 'No caption'}</div>
                    ${mediaContent}
                    ${post.hashtags?.length ? `
                        <div style="margin-bottom: 10px;">
                            ${post.hashtags.map(tag => `<span style="background: #667eea20; padding: 2px 8px; border-radius: 3px; margin-right: 5px; font-size: 12px;">#${tag}</span>`).join('')}
                        </div>
                    ` : ''}
                </div>
                <div class="post-stats">
                    <div class="stat ${likeClass}" onclick="demo.toggleLike(${post.id}, ${post.is_liked})">
                        <i class="${likeIcon}"></i>
                        <span>${post.likes_count || 0}</span>
                    </div>
                    <div class="stat">
                        <i class="far fa-comment"></i>
                        <span>${post.comments_count || 0}</span>
                    </div>
                    <div class="stat" style="margin-left: auto;" onclick="demo.deletePost(${post.id})">
                        <i class="fas fa-trash"></i>
                    </div>
                </div>
            `;

                console.log(`✅ Created post element for post ${post.id}`);
                return div;
            }

            toggleLike(postId, isLiked) {
                console.log(`🔄 toggleLike called for post ${postId}. Currently liked: ${isLiked}`);
                if (isLiked) {
                    this.unlikePost(postId);
                } else {
                    this.likePost(postId);
                }
            }

            updatePostLikeStatus(postId, isLiked, likesCount) {
                console.log(`❤️ updatePostLikeStatus called - Post: ${postId}, Liked: ${isLiked}, Count: ${likesCount}`);

                // Update in feed
                this.updatePostStat('feed-posts', postId, isLiked, likesCount, 'like');

                // Update in user posts
                this.updatePostStat('user-posts-list', postId, isLiked, likesCount, 'like');

                // Update in search results
                this.updatePostStat('search-results-list', postId, isLiked, likesCount, 'like');
            }

            updatePostCommentCount(postId, commentsCount) {
                console.log(`💬 updatePostCommentCount called - Post: ${postId}, Count: ${commentsCount}`);

                // Update in all lists
                ['feed-posts', 'user-posts-list', 'search-results-list'].forEach(containerId => {
                    const container = document.getElementById(containerId);
                    const postElement = container?.querySelector(`[data-post-id="${postId}"]`);
                    if (postElement) {
                        const commentStat = postElement.querySelector('.stat:nth-child(2) span');
                        if (commentStat) {
                            commentStat.textContent = commentsCount;
                            console.log(`✅ Updated comment count for post ${postId} in ${containerId}`);
                        }
                    }
                });
            }

            updatePostStat(containerId, postId, isLiked, likesCount, statType) {
                console.log(`📊 updatePostStat called - Container: ${containerId}, Post: ${postId}, Type: ${statType}`);

                const container = document.getElementById(containerId);
                if (!container) {
                    console.log(`⚠️ Container not found: ${containerId}`);
                    return;
                }

                const postElement = container.querySelector(`[data-post-id="${postId}"]`);
                if (!postElement) {
                    console.log(`⚠️ Post element not found for post ${postId} in ${containerId}`);
                    return;
                }

                if (statType === 'like') {
                    const likeStat = postElement.querySelector('.stat:first-child');
                    const likeIcon = likeStat.querySelector('i');
                    const likeCount = likeStat.querySelector('span');

                    if (isLiked) {
                        likeStat.classList.add('active');
                        likeIcon.className = 'fas fa-heart';
                    } else {
                        likeStat.classList.remove('active');
                        likeIcon.className = 'far fa-heart';
                    }

                    likeCount.textContent = likesCount;
                    console.log(`✅ Updated like status for post ${postId} in ${containerId}`);
                }
            }

            removePost(postId) {
                console.log(`🗑️ removePost called for post ${postId}`);

                // Remove from feed
                this.removePostFromContainer('feed-posts', postId);

                // Remove from user posts
                this.removePostFromContainer('user-posts-list', postId);

                // Remove from search results
                this.removePostFromContainer('search-results-list', postId);
            }

            removePostFromContainer(containerId, postId) {
                console.log(`🗑️ Removing post ${postId} from ${containerId}`);

                const container = document.getElementById(containerId);
                const postElement = container?.querySelector(`[data-post-id="${postId}"]`);
                if (postElement) {
                    postElement.remove();
                    console.log(`✅ Removed post ${postId} from ${containerId}`);
                } else {
                    console.log(`⚠️ Post ${postId} not found in ${containerId}`);
                }
            }

            deletePost(postId) {
                console.log(`🗑️ deletePost called for post ${postId}`);
                if (confirm('Are you sure you want to delete this post?')) {
                    console.log(`✅ User confirmed deletion of post ${postId}`);
                    this.sendMessage('delete_post', {
                        post_id: postId
                    });
                } else {
                    console.log(`❌ User cancelled deletion of post ${postId}`);
                }
            }

            switchTab(tabName) {
                console.log(`🔄 Switching to tab: ${tabName}`);

                // Update tab buttons
                document.querySelectorAll('.tab-button').forEach(btn => {
                    const isActive = btn.dataset.tab === tabName;
                    btn.classList.toggle('active', isActive);
                    if (isActive) console.log(`✅ Activated tab button: ${tabName}`);
                });

                // Update tab content
                document.querySelectorAll('.tab-content').forEach(content => {
                    const isActive = content.id === tabName;
                    content.classList.toggle('active', isActive);
                    if (isActive) console.log(`✅ Activated tab content: ${tabName}`);
                });

                // Load data if needed
                if (tabName === 'user-posts') {
                    console.log(`📋 User posts tab selected, loading user posts`);
                    this.getUserPosts();
                }
            }

            updateConnectionStatus() {
                console.log(`🔄 updateConnectionStatus called. Connected: ${this.connected}`);

                const statusElement = document.querySelector('.connection-status');
                if (this.connected) {
                    statusElement.classList.remove('disconnected');
                    statusElement.classList.add('connected');
                    statusElement.innerHTML = '<span class="status-dot"></span><span>Connected</span>';
                    console.log('✅ Connection status updated to Connected');
                } else {
                    statusElement.classList.remove('connected');
                    statusElement.classList.add('disconnected');
                    statusElement.innerHTML = '<span class="status-dot"></span><span>Disconnected</span>';
                    console.log('✅ Connection status updated to Disconnected');
                }
            }

            logEvent(type, message) {
                console.log(`📝 Event logged - Type: ${type}, Message: ${message}`);

                const now = new Date();
                const time = now.toLocaleTimeString();
                const event = {
                    time: time,
                    type: type,
                    message: message
                };

                this.events.unshift(event);
                if (this.events.length > 50) {
                    console.log(`📋 Trimming events log from ${this.events.length} to 50`);
                    this.events = this.events.slice(0, 50);
                }

                this.updateEventsLog();
            }

            updateEventsLog() {
                console.log('📋 Updating events log display');
                const logContainer = document.getElementById('events-log');
                if (!logContainer) {
                    console.error('❌ Events log container not found');
                    return;
                }

                logContainer.innerHTML = this.events.map(event => `
                <div class="event">
                    <span class="event-time">[${event.time}]</span>
                    <strong>${event.type}:</strong> ${event.message}
                </div>
            `).join('');

                console.log(`✅ Events log updated with ${this.events.length} events`);
            }
        }

        // Initialize the demo
        console.log('🚀 Initializing PostsWebSocketDemo...');
        const demo = new PostsWebSocketDemo();
        console.log('🚀 PostsWebSocketDemo instance created as global variable "demo"');
        console.log('💡 You can access the demo instance in console by typing: demo');
    </script>










</body>

</html>









<?php
foot();
?>


