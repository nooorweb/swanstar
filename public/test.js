// Base URL - apne server ka address yahan dalo
const BASE_URL = 'http://137.184.184.53/'; // Ya jo bhi aapka local server path hai

// WebSocket connection
let websocket = null;

// DOM fully load hone ka wait karo
document.addEventListener('DOMContentLoaded', function() {
    // Create room form handling
    document.getElementById('createRoomForm').addEventListener('submit', createRoom);
    
    // Join room form handling
    document.getElementById('joinRoomForm').addEventListener('submit', joinRoom);
    
    // Private room select karne par password field show/hide
    document.getElementById('isPrivate').addEventListener('change', function() {
        const passwordGroup = document.getElementById('passwordGroup');
        passwordGroup.style.display = this.value === '1' ? 'block' : 'none';
    });
    
    // Initial rooms load karo
    loadRooms();
});

// ✅ Create Room Function
async function createRoom(e) {
    e.preventDefault();
    
    const formData = {
        user_id: document.getElementById('createUserId').value,
        room_name: document.getElementById('roomName').value,
        topic: document.getElementById('topic').value,
        is_private: document.getElementById('isPrivate').value,
        password: document.getElementById('password').value,
        max_participants: document.getElementById('maxParticipants').value,
        status: 'open'
    };
    
    try {
        const response = await fetch(`${BASE_URL}/room.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: new URLSearchParams(formData)
        });
        
        const result = await response.json();
        showResult('createResult', result);
        
        // Agar room successfully create hua toh room ID join form mein auto-fill karo
        if (result.status === 'success') {
            document.getElementById('roomId').value = result.room.room_id;
            // Rooms list refresh karo
            loadRooms();
        }
        
    } catch (error) {
        showResult('createResult', {
            status: 'error',
            message: 'Network error: ' + error.message
        });
    }
}

// ✅ Join Room Function
async function joinRoom(e) {
    e.preventDefault();
    
    const formData = {
        user_id: document.getElementById('joinUserId').value,
        room_id: document.getElementById('roomId').value,
        password: document.getElementById('joinPassword').value
    };
    
    try {
        const response = await fetch(`${BASE_URL}/join_room.php`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: new URLSearchParams(formData)
        });
        
        const result = await response.json();
        showResult('joinResult', result);
        
        // Agar join successful hua toh rooms list refresh karo
        if (result.status === 'success') {
            loadRooms();
        }
        
    } catch (error) {
        showResult('joinResult', {
            status: 'error',
            message: 'Network error: ' + error.message
        });
    }
}

// ✅ Result Show Karne Wala Function
function showResult(elementId, result) {
    const element = document.getElementById(elementId);
    element.textContent = result.message;
    element.className = 'result ' + (result.status === 'success' ? 'success' : 'error');
    element.style.display = 'block';
    
    // 5 seconds baad result hide ho jaye
    setTimeout(() => {
        element.style.display = 'none';
    }, 5000);
}

// ✅ Rooms List Load Karne Wala Function
async function loadRooms() {
    try {
        // Ye temporary hai - aapko rooms list ka alaga API endpoint banana hoga
        const response = await fetch(`${BASE_URL}/get_rooms.php`);
        const result = await response.json();
        
        if (result.status === 'success') {
            displayRooms(result.rooms);
        }
    } catch (error) {
        console.error('Rooms load karne mein error:', error);
    }
}

// ✅ Rooms Display Karne Wala Function
function displayRooms(rooms) {
    const roomsList = document.getElementById('roomsList');
    
    if (!rooms || rooms.length === 0) {
        roomsList.innerHTML = '<div class="room-item">No active rooms found</div>';
        return;
    }
    
    roomsList.innerHTML = rooms.map(room => `
        <div class="room-item">
            <strong>${room.name}</strong> (ID: ${room.id})<br>
            <small>Code: ${room.room_code} | Creator: ${room.creator_name}</small><br>
            <small>Participants: ${room.participant_count || 0} | Status: ${room.status}</small>
        </div>
    `).join('');
}

// ✅ WebSocket Connect Karne Wala Function
function connectWebSocket() {
    const userId = document.getElementById('createUserId').value || '1';
    
    try {
        // WebSocket server ka address yahan dalo
        websocket = new WebSocket(`ws://localhost:8080?user_id=${userId}`);
        
        websocket.onopen = function(event) {
            updateWebSocketStatus('connected', 'WebSocket: Connected');
            addEventLog('WebSocket connection established');
        };
        
        websocket.onmessage = function(event) {
            const data = JSON.parse(event.data);
            handleWebSocketMessage(data);
        };
        
        websocket.onclose = function(event) {
            updateWebSocketStatus('disconnected', 'WebSocket: Disconnected');
            addEventLog('WebSocket connection closed');
        };
        
        websocket.onerror = function(error) {
            updateWebSocketStatus('disconnected', 'WebSocket: Connection Failed');
            addEventLog('WebSocket error: ' + error);
        };
        
    } catch (error) {
        alert('WebSocket connection failed: ' + error.message);
    }
}

// ✅ WebSocket Disconnect Karne Wala Function
function disconnectWebSocket() {
    if (websocket) {
        websocket.close();
        websocket = null;
    }
}

// ✅ WebSocket Status Update Karne Wala Function
function updateWebSocketStatus(status, message) {
    const statusElement = document.getElementById('websocketStatus');
    statusElement.textContent = message;
    statusElement.className = `websocket-status ${status}`;
}

// ✅ WebSocket Messages Handle Karne Wala Function
function handleWebSocketMessage(data) {
    console.log('WebSocket message:', data);
    
    switch (data.type) {
        case 'new_rooms':
            addEventLog(`📢 New room created: ${data.data.length} room(s)`);
            loadRooms(); // Refresh rooms list
            break;
            
        case 'participants_updated':
            addEventLog(`👥 Participants updated: ${data.data.length} join(s)`);
            loadRooms(); // Refresh rooms list
            break;
            
        case 'rooms_updated':
            addEventLog(`🔄 Rooms updated: ${data.data.length} room(s) changed`);
            loadRooms(); // Refresh rooms list
            break;
            
        case 'user_joined_room':
            addEventLog(`✅ User ${data.user_id} joined room ${data.room_id}`);
            break;
            
        case 'user_left_room':
            addEventLog(`🚪 User ${data.user_id} left room ${data.room_id}`);
            break;
            
        default:
            addEventLog(`📨 Unknown event: ${data.type}`);
    }
}

// ✅ Event Log Add Karne Wala Function
function addEventLog(message) {
    const eventsLog = document.getElementById('eventsLog');
    const timestamp = new Date().toLocaleTimeString();
    const logEntry = document.createElement('div');
    logEntry.className = 'room-item';
    logEntry.innerHTML = `<small>[${timestamp}]</small> ${message}`;
    
    eventsLog.prepend(logEntry);
    
    // Maximum 10 events show karo
    if (eventsLog.children.length > 10) {
        eventsLog.removeChild(eventsLog.lastChild);
    }
}