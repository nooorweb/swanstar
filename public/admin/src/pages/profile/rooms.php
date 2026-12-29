<?php
include_once __DIR__ . '/../../config.php';  
include_once __DIR__ . '/../../function.php';

head();
$currentAdminId = (int) ($_SESSION['user_id'] ?? 1);
?>

<h1 class="mb-4">Room Management</h1>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Room Management Dashboard</h5>
        <button class="btn btn-light btn-sm" id="refreshRooms">
            <i class="fas fa-sync-alt"></i> Refresh
        </button>
    </div>
    <div class="card-body">
        <div class="alert alert-info d-flex align-items-center mb-3">
            <i class="fas fa-info-circle me-2"></i>
            <div>
                <strong>API Status:</strong> 
                <span id="apiStatus">Checking...</span>
            </div>
        </div>
        
        <div class="row mb-4">
            <div class="col-md-4">
                <div class="card bg-primary text-white">
                    <div class="card-body text-center">
                        <h6 class="card-title">
                            <i class="fas fa-door-open me-2"></i>Total Rooms
                        </h6>
                        <h3 id="totalRooms" class="mb-0">0</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card bg-success text-white">
                    <div class="card-body text-center">
                        <h6 class="card-title">
                            <i class="fas fa-users me-2"></i>Active Rooms
                        </h6>
                        <h3 id="activeRooms" class="mb-0">0</h3>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card bg-info text-white">
                    <div class="card-body text-center">
                        <h6 class="card-title">
                            <i class="fas fa-user-friends me-2"></i>Total Users
                        </h6>
                        <h3 id="totalUsers" class="mb-0">0</h3>
                    </div>
                </div>
            </div>
        </div>
        <!-- In the Management Tab, add these cards -->
<div class="row mb-3">
    <div class="col-md-4">
        <div class="card">
            <div class="card-body">
                <h6 class="card-title">View All Users</h6>
                <p class="card-text">View and manage all users in the system</p>
                <button class="btn btn-primary w-100" id="viewAllUsersBtn">
                    <i class="fas fa-users me-1"></i> View All Users
                </button>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card">
            <div class="card-body">
                <h6 class="card-title">Assign to Seat</h6>
                <p class="card-text">Assign a user to a specific seat</p>
                <button class="btn btn-info w-100" id="assignToSeatBtn">
                    <i class="fas fa-chair me-1"></i> Assign to Seat
                </button>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card">
            <div class="card-body">
                <h6 class="card-title">Remove from Seat</h6>
                <p class="card-text">Remove a user from their seat</p>
                <button class="btn btn-warning w-100" onclick="document.getElementById('removeSeatUserId').focus()">
                    <i class="fas fa-user-minus me-1"></i> Remove from Seat
                </button>
            </div>
        </div>
    </div>
</div>
        <div class="d-flex gap-2 mb-3 flex-wrap align-items-center">
            <button class="btn btn-success" id="createRoomBtn">
                <i class="fas fa-plus me-1"></i> Create Room
            </button>
            <button class="btn btn-outline-danger" id="viewBannedRoomDpsBtn" type="button">
                <i class="fas fa-ban me-1"></i> Banned DPs
            </button>
            <button class="btn btn-info" id="searchUsersBtn">
                <i class="fas fa-search me-1"></i> Search Users
            </button>
            <div class="input-group" style="max-width: 480px;">
                <input type="text" class="form-control" id="roomSearchInput"
                       placeholder="Search by user ID, unique ID, room name, or room code...">
                <button class="btn btn-outline-primary" type="button" id="roomSearchBtn">
                    <i class="fas fa-search"></i> Search
                </button>
                <button class="btn btn-outline-secondary" type="button" id="roomSearchClear">Clear</button>
            </div>
        </div>
        
        <div class="table-responsive">
            <table class="table table-striped table-hover" id="roomsTable">
                <thead class="table-dark">
                    <tr>
                        <th>ID</th>
                        <th>Room DP</th>
                        <th>Room Name</th>
                        <th>Room Code</th>
                        <th>Creator</th>
                        <th>Participants</th>
                        <th>Topic</th>
                        <th>Type</th>
                        <th>Lock PIN</th>
                        <th>Status</th>
                        <th>Pin</th>
                        <th>Created At</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="roomsTableBody">
                    <tr>
                        <td colspan="13" class="text-center">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <p class="mt-2">Loading rooms...</p>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Create Room Modal -->
<div class="modal fade" id="createRoomModal" tabindex="-1" aria-labelledby="createRoomModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title" id="createRoomModalLabel">
                    <i class="fas fa-plus me-2"></i>Create New Room
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="createRoomForm">
                    <input type="hidden" id="createAdminId" name="admin_id" value="1">
                    <input type="hidden" name="action" value="create_room">
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><strong>Room Name</strong></label>
                            <input type="text" class="form-control" id="roomName" name="room_name" required>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><strong>Topic (Optional)</strong></label>
                            <input type="text" class="form-control" id="roomTopic" name="topic">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><strong>Room Type</strong></label>
                            <select class="form-control" id="roomType" name="is_private">
                                <option value="0">Public</option>
                                <option value="1">Private</option>
                            </select>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><strong>Max Participants</strong></label>
                            <input type="number" class="form-control" id="maxParticipants" name="max_participants" value="50" min="2" max="100">
                        </div>
                    </div>
                    
                    <div class="mb-3" id="passwordSection" style="display: none;">
                        <label class="form-label"><strong>Room Password</strong></label>
                        <input type="password" class="form-control" id="roomPassword" name="password">
                    </div>

                    <div class="mb-3">
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" id="roomIsPin" name="is_pin" value="true">
                            <label class="form-check-label" for="roomIsPin"><strong>Pin this room</strong></label>
                            <div class="form-text">Pinned rooms appear at the top of the list</div>
                        </div>
                    </div>
                </form>
                
                <div id="createRoomResult" class="mt-3" style="display: none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" id="confirmCreateRoomBtn">
                    <i class="fas fa-plus me-1"></i> Create Room
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Edit Room Modal -->
<div class="modal fade" id="editRoomModal" tabindex="-1" aria-labelledby="editRoomModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title" id="editRoomModalLabel">
                    <i class="fas fa-edit me-2"></i>Edit Room
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="editRoomInfo" class="mb-3 p-3 bg-light rounded">
                    <!-- Room info will be loaded here -->
                </div>
                
                <form id="editRoomForm">
                    <input type="hidden" id="editRoomId" name="room_id">
                    <input type="hidden" id="editAdminId" name="admin_id" value="1">
                    <input type="hidden" name="action" value="update_room">
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><strong>Room Name</strong></label>
                            <input type="text" class="form-control" id="editRoomName" name="room_name" minlength="3" maxlength="100" required>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><strong>Topic</strong></label>
                            <input type="text" class="form-control" id="editRoomTopic" name="topic">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><strong>Room Type</strong></label>
                            <select class="form-control" id="editRoomType" name="is_private">
                                <option value="0">Public</option>
                                <option value="1">Private</option>
                            </select>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><strong>Max Participants</strong></label>
                            <input type="number" class="form-control" id="editMaxParticipants" name="max_participants" min="2" max="100">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Status</strong></label>
                        <select class="form-control" id="editRoomStatus" name="status">
                            <option value="open">Open</option>
                            <option value="closed">Closed</option>
                            <option value="ended">Ended</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label"><strong>Room Picture</strong></label>
                        <div class="d-flex align-items-start gap-3 flex-wrap">
                            <img id="editRoomProfilePreview" src="https://swanstarvoice.online/logo.png" alt="Room picture"
                                 style="width: 88px; height: 88px; object-fit: cover; border-radius: 12px; border: 1px solid #dee2e6; background: #f8f9fa;">
                            <div class="flex-grow-1">
                                <div id="editRoomDpStatusBadge" class="mb-2" style="display: none;">
                                    <span class="badge bg-danger"><i class="fas fa-image me-1"></i>DP Banned</span>
                                    <small class="text-danger d-block mt-1" id="editRoomDpBanReasonText"></small>
                                </div>
                                <input type="file" class="form-control" id="editRoomProfile" name="room_profile" accept="image/jpeg,image/png,image/gif,image/webp">
                                <div class="form-text" id="editRoomProfileHelp">Upload a new image to replace an inappropriate room picture (max 5MB).</div>
                                <div class="form-check mt-2" id="editClearRoomProfileWrapper">
                                    <input type="checkbox" class="form-check-input" id="editClearRoomProfile" name="clear_room_profile" value="true">
                                    <label class="form-check-label" for="editClearRoomProfile">Remove current picture</label>
                                </div>
                                <div id="editRoomDpUnbanSection" class="mt-2" style="display: none;">
                                    <button type="button" class="btn btn-outline-success btn-sm" id="editRoomDpUnbanBtn">
                                        <i class="fas fa-check-circle me-1" aria-hidden="true"></i> Lift Room DP Ban
                                    </button>
                                    <div class="form-text text-muted">Lifting the DP ban allows this room to upload a new picture again.</div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="mb-3" id="editPasswordSection" style="display: none;">
                        <label class="form-label"><strong>New Password (leave blank to keep current)</strong></label>
                        <input type="password" class="form-control" id="editRoomPassword" name="password">
                    </div>

                    <div class="mb-3">
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" id="editRoomIsPin" name="is_pin" value="true">
                            <label class="form-check-label" for="editRoomIsPin"><strong>Pin this room</strong></label>
                            <div class="form-text">Pinned rooms appear at the top of the list</div>
                        </div>
                    </div>
                </form>
                
                <div id="editRoomResult" class="mt-3" style="display: none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-warning" id="confirmEditRoomBtn">
                    <i class="fas fa-save me-1"></i> Update Room
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Ban Room DP Modal -->
<div class="modal fade" id="banRoomDpModal" tabindex="-1" aria-labelledby="banRoomDpModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title" id="banRoomDpModalLabel"><i class="fas fa-ban me-2"></i>Ban Room DP</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="banRoomDpRoomId">
                <div id="banRoomDpInfo" class="d-flex align-items-center gap-3 rounded bg-light p-3 mb-3"></div>
                <label class="form-label" for="banRoomDpReason"><strong>Reason</strong></label>
                <textarea class="form-control" id="banRoomDpReason" rows="3" maxlength="500" required
                          placeholder="Explain why this room picture must be blocked"></textarea>
                <div class="form-text">The exact image will be removed from every room and blocked from future uploads. Affected rooms cannot upload another DP until this ban is lifted.</div>
                <div id="banRoomDpResult" class="mt-3" style="display:none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmBanRoomDpBtn">
                    <i class="fas fa-ban me-1"></i> Ban DP
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Banned Room DPs Modal -->
<div class="modal fade" id="bannedRoomDpsModal" tabindex="-1" aria-labelledby="bannedRoomDpsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title" id="bannedRoomDpsModalLabel"><i class="fas fa-shield-alt me-2"></i>Banned Room DPs</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-dark">
                            <tr>
                                <th>Room</th>
                                <th>Owner</th>
                                <th>SHA-256</th>
                                <th>Reason</th>
                                <th>Admin</th>
                                <th>Banned At</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody id="bannedRoomDpsTableBody">
                            <tr><td colspan="8" class="text-center text-muted">Loading banned DPs...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" id="refreshBannedRoomDpsBtn"><i class="fas fa-sync-alt me-1"></i>Refresh</button>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<!-- All Users Modal -->
<div class="modal fade" id="allUsersModal" tabindex="-1" aria-labelledby="allUsersModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="allUsersModalLabel">
                    <i class="fas fa-users me-2"></i>All Users
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="input-group" style="max-width: 300px;">
                        <input type="text" class="form-control" id="searchAllUsers" placeholder="Search users...">
                        <button class="btn btn-outline-secondary" type="button" id="searchAllUsersBtn">
                            <i class="fas fa-search"></i>
                        </button>
                    </div>
                    <button class="btn btn-success" id="refreshAllUsersBtn">
                        <i class="fas fa-sync-alt me-1"></i> Refresh
                    </button>
                </div>
                
                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead class="table-dark">
                            <tr>
                                <th>ID</th>
                                <th>Username</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Country</th>
                                <th>Rooms</th>
                                <th>Seats</th>
                                <th>Created At</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="allUsersTableBody">
                            <tr>
                                <td colspan="9" class="text-center">
                                    <div class="spinner-border text-primary" role="status">
                                        <span class="visually-hidden">Loading...</span>
                                    </div>
                                    <p class="mt-2">Loading users...</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Assign Seat Modal -->
<div class="modal fade" id="assignSeatModal" tabindex="-1" aria-labelledby="assignSeatModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title" id="assignSeatModalLabel">
                    <i class="fas fa-chair me-2"></i>Assign User to Seat
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="assignSeatForm">
                    <input type="hidden" id="assignSeatRoomId" name="room_id">
                    <input type="hidden" id="assignSeatAdminId" name="admin_id" value="1">
                    <input type="hidden" name="action" value="assign_seat">
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><strong>User ID</strong></label>
                            <input type="number" class="form-control" id="assignSeatUserId" name="target_user_id" required>
                            <small class="text-muted">Enter the user ID to assign to a seat</small>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><strong>Seat Number</strong></label>
                            <select class="form-control" id="assignSeatNumber" name="seat_number" required>
                                <option value="">Select a seat...</option>
                                <!-- Seat options will be loaded here -->
                            </select>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <button type="button" class="btn btn-outline-primary btn-sm" id="loadAvailableSeatsBtn">
                            <i class="fas fa-sync-alt me-1"></i> Load Available Seats
                        </button>
                    </div>
                </form>
                
                <div id="assignSeatResult" class="mt-3" style="display: none;"></div>
                
                <div class="mt-3">
                    <h6>Available Seats</h6>
                    <div id="seatsGrid" class="row">
                        <!-- Seats will be displayed here -->
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-info" id="confirmAssignSeatBtn">
                    <i class="fas fa-chair me-1"></i> Assign to Seat
                </button>
            </div>
        </div>
    </div>
</div>
<!-- Room Details Modal -->
<div class="modal fade" id="roomDetailsModal" tabindex="-1" aria-labelledby="roomDetailsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title" id="roomDetailsModalLabel">
                    <i class="fas fa-info-circle me-2"></i>Room Details
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="roomDetailsInfo" class="mb-3 p-3 bg-light rounded">
                    <!-- Room details will be loaded here -->
                </div>
                
                <ul class="nav nav-tabs" id="roomDetailsTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="users-tab" data-bs-toggle="tab" data-bs-target="#users" type="button" role="tab" aria-controls="users" aria-selected="true">
                            <i class="fas fa-users me-1"></i> Room Users
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="transactions-tab" data-bs-toggle="tab" data-bs-target="#transactions" type="button" role="tab" aria-controls="transactions" aria-selected="false">
                            <i class="fas fa-exchange-alt me-1"></i> Transactions
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="room-chat-tab" data-bs-toggle="tab" data-bs-target="#room-chat" type="button" role="tab" aria-controls="room-chat" aria-selected="false">
                            <i class="fas fa-comments me-1"></i> Chat
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="management-tab" data-bs-toggle="tab" data-bs-target="#management" type="button" role="tab" aria-controls="management" aria-selected="false">
                            <i class="fas fa-cog me-1"></i> Management
                        </button>
                    </li>
                </ul>
                
                <div class="tab-content p-3 border border-top-0" id="roomDetailsTabContent">
                    <!-- Users Tab -->
                    <div class="tab-pane fade show active" id="users" role="tabpanel" aria-labelledby="users-tab">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h6>Room Participants</h6>
<button class="btn btn-sm btn-success" id="addMemberBtn" onclick="showAddMemberModal(currentRoomId)">
    <i class="fas fa-user-plus me-1"></i> Add Member
</button>

<!-- Also add a button to view all members -->
<button class="btn btn-sm btn-info ms-2" onclick="showRoomMembersModal(currentRoomId)">
    <i class="fas fa-users me-1"></i> View All Members
</button>

                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead class="table-dark">
                                    <tr>
                                        <th>User ID</th>
                                        <th>Username</th>
                                        <th>Name</th>
                                        <th>Email</th>
                                        <th>Seat Number</th>
                                        <th>Is Host</th>
                                        <th>Joined At</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody id="roomUsersTableBody">
                                    <!-- Room users will be loaded here -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                    
                    <!-- Transactions Tab -->
                    <div class="tab-pane fade" id="transactions" role="tabpanel" aria-labelledby="transactions-tab">
                        <h6>Room Transactions</h6>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead class="table-dark">
                                    <tr>
                                        <th>ID</th>
                                        <th>Sender</th>
                                        <th>Receiver</th>
                                        <th>Gold Coins</th>
                                        <th>Diamond Coins</th>
                                        <th>Type</th>
                                        <th>Date</th>
                                    </tr>
                                </thead>
                                <tbody id="roomTransactionsTableBody">
                                    <!-- Transactions will be loaded here -->
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Chat Tab -->
                    <div class="tab-pane fade" id="room-chat" role="tabpanel" aria-labelledby="room-chat-tab">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h6 class="mb-0">Room Chat Messages</h6>
                            <button class="btn btn-sm btn-outline-primary" onclick="loadRoomMessages(currentRoomId)">
                                <i class="fas fa-sync-alt me-1"></i> Refresh
                            </button>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead class="table-dark">
                                    <tr><th>ID</th><th>User ID</th><th>User</th><th>Message</th><th>Created</th></tr>
                                </thead>
                                <tbody id="roomMessagesTableBody">
                                    <tr><td colspan="5" class="text-muted text-center">Open a room to load messages</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    
                    <!-- Management Tab -->
                    <div class="tab-pane fade" id="management" role="tabpanel" aria-labelledby="management-tab">
                        <h6>Room Management</h6>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="card">
                                    <div class="card-body">
                                        <h6 class="card-title">Add User to Room</h6>
                                        <form id="addMemberForm">
                                            <input type="hidden" id="addMemberRoomId" name="room_id">
                                            <input type="hidden" id="addMemberAdminId" name="admin_id" value="1">
                                            <input type="hidden" name="action" value="add_member">
                                            
                                            <div class="mb-3">
                                                <label class="form-label"><strong>User ID</strong></label>
                                                <input type="number" class="form-control" id="addMemberUserId" name="target_user_id" required>
                                            </div>
                                            <button type="button" class="btn btn-success w-100" id="confirmAddMemberBtn">
                                                <i class="fas fa-user-plus me-1"></i> Add User
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="card">
                                    <div class="card-body">
                                        <h6 class="card-title">Remove User from Seat</h6>
                                        <form id="removeSeatForm">
                                            <input type="hidden" id="removeSeatRoomId" name="room_id">
                                            <input type="hidden" id="removeSeatAdminId" name="admin_id" value="1">
                                            <input type="hidden" name="action" value="remove_seat_user">
                                            
                                            <div class="mb-3">
                                                <label class="form-label"><strong>User ID</strong></label>
                                                <input type="number" class="form-control" id="removeSeatUserId" name="target_user_id" required>
                                            </div>
                                            <button type="button" class="btn btn-warning w-100" id="confirmRemoveSeatBtn">
                                                <i class="fas fa-user-minus me-1"></i> Remove from Seat
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                       <div class="mt-3">
    <div class="alert alert-danger">
        <h6><i class="fas fa-exclamation-triangle me-2"></i>Danger Zone</h6>
        <p class="mb-2">These actions cannot be undone. Proceed with caution.</p>
        <button class="btn btn-danger" onclick="deleteRoomPrompt(<?php echo $roomId ?? 'currentRoomId'; ?>)">
            <i class="fas fa-trash me-1"></i> Delete Room
        </button>
    </div>
</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>



<!-- Search Users Modal -->
<div class="modal fade" id="searchUsersModal" tabindex="-1" aria-labelledby="searchUsersModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title" id="searchUsersModalLabel">
                    <i class="fas fa-search me-2"></i>Search Users
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="searchUsersForm">
                    <input type="hidden" name="action" value="search_users">
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Search Term</strong></label>
                        <input type="text" class="form-control" id="searchTerm" name="search_term" placeholder="Search by username, name, or email..." required>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label"><strong>Result Limit</strong></label>
                        <input type="number" class="form-control" id="searchLimit" name="limit" value="20" min="1" max="100">
                    </div>
                    
                    <button type="button" class="btn btn-primary w-100" id="confirmSearchUsersBtn">
                        <i class="fas fa-search me-1"></i> Search Users
                    </button>
                </form>
                
                <div id="searchUsersResult" class="mt-3" style="display: none;"></div>
                
                <div class="table-responsive mt-3">
                    <table class="table table-sm table-hover">
                        <thead class="table-dark">
                            <tr>
                                <th>ID</th>
                                <th>Username</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Country</th>
                                <th>Created At</th>
                            </tr>
                        </thead>
                        <tbody id="searchUsersTableBody">
                            <!-- Search results will be loaded here -->
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Enhanced Delete Confirmation Modal -->
<div class="modal fade" id="deleteConfirmModal" tabindex="-1" aria-labelledby="deleteConfirmModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title" id="deleteConfirmModalLabel">
                    <i class="fas fa-exclamation-triangle me-2"></i>Confirm Room Deletion
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger">
                    <h6><i class="fas fa-skull-crossbones me-2"></i>Danger Zone</h6>
                    <p class="mb-2"><strong>This action cannot be undone!</strong></p>
                </div>
                
                <div id="deleteRoomInfo" class="mb-3 p-3 bg-light rounded">
                    <!-- Room info will be loaded here -->
                </div>
                
                <p class="text-danger"><strong>All of the following will be permanently deleted:</strong></p>
                <ul class="text-danger">
                    <li>Room data and configuration</li>
                    <li>All participant records</li>
                    <li>Seat assignments</li>
                    <li>Room transactions</li>
                    <li>Chat history (if any)</li>
                </ul>
                
                <div class="mb-3">
                    <label for="confirmDeleteInput" class="form-label">
                        Type <strong>"DELETE"</strong> to confirm:
                    </label>
                    <input type="text" class="form-control" id="confirmDeleteInput" placeholder="Type DELETE here">
                    <div class="form-text">This is case-sensitive</div>
                </div>
                
                <div id="deleteRoomResult" class="mt-3" style="display: none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-times me-1"></i> Cancel
                </button>
                <button type="button" class="btn btn-danger" id="confirmDeleteRoomBtn" disabled>
                    <i class="fas fa-trash me-1"></i> Delete Room Permanently
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Add Member Modal -->
<div class="modal fade" id="addMemberModal" tabindex="-1" aria-labelledby="addMemberModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title" id="addMemberModalLabel">
                    <i class="fas fa-user-plus me-2"></i>Add Members to Room
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <!-- Search Section -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h6 class="mb-0"><i class="fas fa-search me-2"></i>Search Users</h6>
                    </div>
                    <div class="card-body">
                        <div class="input-group">
                            <input type="text" class="form-control" id="userSearchInput" placeholder="Search by username, name, or email...">
                            <button class="btn btn-primary" type="button" onclick="searchUsersForRoom()">
                                <i class="fas fa-search me-1"></i> Search
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Search Results -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h6 class="mb-0"><i class="fas fa-list me-2"></i>Search Results</h6>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead class="table-dark">
                                    <tr>
                                        <th>ID</th>
                                        <th>Username</th>
                                        <th>Name</th>
                                        <th>Email</th>
                                        <th>Country</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody id="searchResultsTable">
                                    <tr>
                                        <td colspan="6" class="text-center text-muted">
                                            <i class="fas fa-search"></i> Use the search above to find users
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Available Users -->
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h6 class="mb-0"><i class="fas fa-users me-2"></i>Available Users</h6>
                        <button class="btn btn-sm btn-outline-primary" onclick="loadAvailableUsers(currentRoomId)">
                            <i class="fas fa-sync-alt me-1"></i> Refresh
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm table-hover">
                                <thead class="table-dark">
                                    <tr>
                                        <th>ID</th>
                                        <th>Username</th>
                                        <th>Name</th>
                                        <th>Email</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody id="availableUsersTable">
                                    <tr>
                                        <td colspan="5" class="text-center">
                                            <div class="spinner-border text-primary" role="status">
                                                <span class="visually-hidden">Loading...</span>
                                            </div>
                                            <p class="mt-2">Loading available users...</p>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Room Members Modal -->
<div class="modal fade" id="roomMembersModal" tabindex="-1" aria-labelledby="roomMembersModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title" id="roomMembersModalLabel">
                    <i class="fas fa-users me-2"></i>Room Members
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <button class="btn btn-success" onclick="showAddMemberModal(currentRoomId)">
                        <i class="fas fa-user-plus me-1"></i> Add Members
                    </button>
                    <button class="btn btn-outline-primary" onclick="loadRoomMembers(currentRoomId)">
                        <i class="fas fa-sync-alt me-1"></i> Refresh
                    </button>
                </div>

                <div class="table-responsive">
                    <table class="table table-striped table-hover">
                        <thead class="table-dark">
                            <tr>
                                <th>User ID</th>
                                <th>Username</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Role</th>
                                <th>Seat</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="roomMembersTable">
                            <tr>
                                <td colspan="7" class="text-center">
                                    <div class="spinner-border text-primary" role="status">
                                        <span class="visually-hidden">Loading...</span>
                                    </div>
                                    <p class="mt-2">Loading room members...</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
// Configuration
// Configuration
const ADMIN_ID = <?php echo $currentAdminId; ?>;
const API_CONFIG = {
    BASE_URL: 'https://swanstarvoice.online',
    AUTH_TOKEN: '<CHANGE_ME>',
    ENDPOINTS: {
        ROOM_MANAGER: '/admin_room_manager.php'
    }
};

// Global variables
let currentRoomId = null;
let currentRoomDetails = null;

document.addEventListener('DOMContentLoaded', function() {
    const roomsTableBody = document.getElementById('roomsTableBody');
    const refreshRoomsBtn = document.getElementById('refreshRooms');
    const apiStatus = document.getElementById('apiStatus');
    const createRoomBtn = document.getElementById('createRoomBtn');
    const searchUsersBtn = document.getElementById('searchUsersBtn');
    const roomSearchInput = document.getElementById('roomSearchInput');
    const roomSearchBtn = document.getElementById('roomSearchBtn');
    const roomSearchClear = document.getElementById('roomSearchClear');
    const roomTypeSelect = document.getElementById('roomType');
    const editRoomTypeSelect = document.getElementById('editRoomType');
    const confirmCreateRoomBtn = document.getElementById('confirmCreateRoomBtn');
    const confirmEditRoomBtn = document.getElementById('confirmEditRoomBtn');
    const addMemberBtn = document.getElementById('addMemberBtn');
    const confirmAddMemberBtn = document.getElementById('confirmAddMemberBtn');
    const confirmRemoveSeatBtn = document.getElementById('confirmRemoveSeatBtn');
    const deleteRoomBtn = document.getElementById('deleteRoomBtn');
    const confirmSearchUsersBtn = document.getElementById('confirmSearchUsersBtn');
    const editRoomProfileInput = document.getElementById('editRoomProfile');
    const editClearRoomProfile = document.getElementById('editClearRoomProfile');

    if (editRoomProfileInput) {
        editRoomProfileInput.addEventListener('change', function() {
            const preview = document.getElementById('editRoomProfilePreview');
            if (!preview || !this.files || !this.files[0]) {
                return;
            }
            if (editClearRoomProfile) {
                editClearRoomProfile.checked = false;
            }
            preview.src = URL.createObjectURL(this.files[0]);
        });
    }
    if (editClearRoomProfile) {
        editClearRoomProfile.addEventListener('change', function() {
            if (!this.checked) {
                return;
            }
            const preview = document.getElementById('editRoomProfilePreview');
            const profileInput = document.getElementById('editRoomProfile');
            if (profileInput) {
                profileInput.value = '';
            }
            if (preview) {
                preview.src = `${API_CONFIG.BASE_URL}/logo.png`;
            }
        });
    }

    // Load rooms on page load
    loadRooms();
    
    // Refresh rooms when button is clicked
    refreshRoomsBtn.addEventListener('click', () => {
        loadRooms();
    });

    if (roomSearchBtn) {
        roomSearchBtn.addEventListener('click', () => loadRooms(true));
    }
    if (roomSearchClear) {
        roomSearchClear.addEventListener('click', () => {
            if (roomSearchInput) roomSearchInput.value = '';
            loadRooms();
        });
    }
    if (roomSearchInput) {
        roomSearchInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                loadRooms(true);
            }
        });
    }
    
    // Create room button
    createRoomBtn.addEventListener('click', () => {
        const createRoomModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('createRoomModal'));
        createRoomModal.show();
    });
    
    // Search users button
    searchUsersBtn.addEventListener('click', () => {
        const searchUsersModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('searchUsersModal'));
        searchUsersModal.show();
    });
    
    // Toggle password field when room type changes
    roomTypeSelect.addEventListener('change', function() {
        const passwordSection = document.getElementById('passwordSection');
        passwordSection.style.display = this.value === '1' ? 'block' : 'none';
    });
    
    editRoomTypeSelect.addEventListener('change', function() {
        const editPasswordSection = document.getElementById('editPasswordSection');
        editPasswordSection.style.display = this.value === '1' ? 'block' : 'none';
    });
    
    // Confirm create room
    confirmCreateRoomBtn.addEventListener('click', createRoom);
    
    // Confirm edit room
    confirmEditRoomBtn.addEventListener('click', updateRoom);
    
    // Add member button
    addMemberBtn.addEventListener('click', () => {
        document.getElementById('addMemberRoomId').value = currentRoomId;
        document.getElementById('addMemberUserId').value = '';
    });
    
    // Confirm add member
    confirmAddMemberBtn.addEventListener('click', addMemberToRoom);
    
    // Confirm remove seat
    confirmRemoveSeatBtn.addEventListener('click', removeSeatUser);
    
    // Delete room button
    deleteRoomBtn.addEventListener('click', deleteRoom);
    
    // Confirm search users
    confirmSearchUsersBtn.addEventListener('click', searchUsers);

    // Function to load rooms from API
    function loadRooms(useSearch, silent = false) {
        const apiUrl = `${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ROOM_MANAGER}`;
        const formData = new FormData();
        formData.append('action', 'get_all_rooms');
        const searchTerm = (document.getElementById('roomSearchInput')?.value || '').trim();
        if (useSearch || searchTerm) {
            formData.append('search', searchTerm);
        }
        
        console.log("🔹 [loadRooms] Called — Fetching rooms from:", apiUrl, "search:", searchTerm, "silent:", silent);

        if (!silent) {
            roomsTableBody.innerHTML = `
                <tr>
                    <td colspan="13" class="text-center">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                        <p class="mt-2">Loading rooms...</p>
                    </td>
                </tr>
            `;
        }
        
        apiStatus.innerHTML = '<span class="text-warning">🔄 Loading...</span>';
        
        // Make API call
        fetch(apiUrl, {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
            },
            body: formData
        })
        .then(response => {
            console.log("📦 [loadRooms] Response received:", response);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            console.log("✅ [loadRooms] Response JSON:", data);
            if (data.status === 'success') {
                apiStatus.innerHTML = '<span class="text-success">✅ Connected</span>';
                console.log(`🏠 [loadRooms] Total rooms fetched: ${data.data?.rooms?.length || 0}`);
                displayRooms(data.data.rooms);
                updateStats(data.data.rooms);
            } else {
                console.warn("⚠️ [loadRooms] API returned error status:", data);
                throw new Error(data.message || 'Failed to fetch rooms');
            }
        })
        .catch(error => {
            console.error('❌ [loadRooms] Error loading rooms:', error);
            apiStatus.innerHTML = '<span class="text-danger">❌ Connection Failed</span>';
            roomsTableBody.innerHTML = `
                <tr>
                    <td colspan="13" class="text-center text-danger">
                        <i class="fas fa-exclamation-triangle"></i> 
                        <div>Failed to load rooms.</div>
                        <small class="text-muted">Error: ${error.message}</small>
                    </td>
                </tr>
            `;
        });
    }
    window.loadRooms = loadRooms;

    // Function to display rooms in the table
    function displayRooms(rooms) {
        console.log("📋 [displayRooms] Rendering rooms in table:", rooms);
        window.roomsCache = window.roomsCache || new Map();
        if (Array.isArray(rooms)) {
            rooms.forEach(r => window.roomsCache.set(Number(r.id), r));
        }

        if (!rooms || rooms.length === 0) {
            roomsTableBody.innerHTML = `
                <tr>
                    <td colspan="13" class="text-center text-muted">
                        <i class="fas fa-door-closed"></i> No rooms found.
                    </td>
                </tr>
            `;
            return;
        }
        
        let html = '';
        rooms.forEach((room) => {
            const createdAt = new Date(room.created_at);
            const formattedDate = createdAt.toLocaleDateString() + ' ' + createdAt.toLocaleTimeString();
            
            const participantCount = room.participant_count || 0;
            const maxParticipants = room.max_participants || 50;
            
            html += `
                <tr id="room-row-${room.id}" data-room-id="${room.id}">
                    <td><strong>${room.id}</strong></td>
                    <td class="text-center" id="room-dp-cell-${room.id}">${renderRoomDpCell(room)}</td>
                    <td>${escapeRoomHtml(room.name || `Room ${Number(room.id)}`)}</td>
                    <td><code>${room.room_code}</code></td>
                    <td>
                        ${room.creator_name || 'Unknown'}
                        <br><small class="text-muted">ID: ${room.creator_id || room.creator_user_id || room.host_user_id || '-'} · UID: ${room.creator_unique_id || room.creator_unique_user_id || room.host_unique_id || room.creator_id || room.host_user_id || '-'}</small>
                    </td>
                    <td>
                        <span class="badge bg-${participantCount >= maxParticipants ? 'danger' : 'primary'}">
                            ${participantCount}/${maxParticipants}
                        </span>
                    </td>
                    <td>${room.topic || '<span class="text-muted"><i class="fas fa-minus"></i> No topic</span>'}</td>
                    <td>
                        <span class="badge ${room.is_private == 1 ? 'bg-warning' : 'bg-success'}">
                            ${room.is_private == 1 ? 'Private' : 'Public'}
                        </span>
                    </td>
                    <td>${room.lock_pin_code ? `<code>${room.lock_pin_code}</code>` : (room.password ? '<span class="text-muted">Hash only</span>' : '<span class="text-muted">—</span>')}</td>
                    <td>
                        <span class="badge ${room.status === 'open' ? 'bg-success' : 'bg-danger'}">
                            ${room.status}
                        </span>
                    </td>
                    <td>
                        <button class="btn btn-sm ${room.is_pin == 1 ? 'btn-warning' : 'btn-outline-secondary'}"
                                onclick="togglePinRoom(${room.id}, ${room.is_pin == 1 ? 'false' : 'true'})"
                                title="${room.is_pin == 1 ? 'Unpin this room' : 'Pin this room'}">
                            <i class="fas fa-thumbtack"></i> ${room.is_pin == 1 ? 'Pinned' : 'Pin'}
                        </button>
                    </td>
                    <td><small class="text-muted">${formattedDate}</small></td>
                    <td>
                      <div class="btn-group btn-group-sm">

    <!-- View Button -->
    <button class="btn btn-outline-info" onclick="viewRoomDetails(${room.id})">
        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" 
             viewBox="0 0 16 16">
            <path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8z"/>
            <path d="M8 5.5a2.5 2.5 0 1 1 0 5 2.5 2.5 0 0 1 0-5z"/>
        </svg>
    </button>

    <!-- Edit Button -->
    <button class="btn btn-outline-warning" onclick="editRoomModal(${room.id})">
        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" 
             viewBox="0 0 16 16">
            <path d="M15.502 1.94a.5.5 0 0 1 0 .706l-1.439 1.439-2.122-2.122 
                     1.439-1.439a.5.5 0 0 1 .706 0l1.416 1.416z"/>
            <path d="M14.061 5.061 6 13.122V16h2.879l8.061-8.061-2.879-2.879z"/>
        </svg>
    </button>

    <!-- Delete Button -->
    <button class="btn btn-outline-danger" onclick="deleteRoomPrompt(${room.id})">
        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" 
             viewBox="0 0 16 16">
            <path d="M5.5 5.5a.5.5 0 0 1 .5.5v7a.5.5 0 0 1-1 0v-7a.5.5 
                     0 0 1 .5-.5zm3 0a.5.5 0 0 1 .5.5v7a.5.5 
                     0 0 1-1 0v-7a.5.5 0 0 1 .5-.5z"/>
            <path fill-rule="evenodd" 
                  d="M14.5 3a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1H.5a.5.5 
                     0 1 1 0-1H5h6h4.5a.5.5 0 0 1 0 1H14.5zM4.118 
                     4.5h7.764l-.82 9.599A1 1 0 0 1 10.07 15H5.93a1 1 
                     0 0 1-.992-.901L4.118 4.5z"/>
        </svg>
    </button>

</div>

                    </td>
                </tr>
            `;
        });
        
        roomsTableBody.innerHTML = html;
    }
    
    // Function to update stats
    function updateStats(rooms) {
        const totalRooms = rooms.length;
        const activeRooms = rooms.filter(room => room.status === 'open').length;
        
        document.getElementById('totalRooms').textContent = totalRooms;
        document.getElementById('activeRooms').textContent = activeRooms;
        document.getElementById('totalUsers').textContent = rooms.reduce((sum, room) => sum + (room.participant_count || 0), 0);
    }
    
    // Function to create room
    function createRoom() {
        const formData = new FormData(document.getElementById('createRoomForm'));
        
        const createBtn = document.getElementById('confirmCreateRoomBtn');
        createBtn.disabled = true;
        createBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Creating...';
        
        console.log('🔄 Starting room creation...');
        
        fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ROOM_MANAGER}`, {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
            },
            body: formData
        })
        .then(response => {
            console.log('📥 Raw create room response:', response);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            console.log('✅ Parsed create room response:', data);
            const resultDiv = document.getElementById('createRoomResult');
            resultDiv.style.display = 'block';
            
            if (data.status === 'success') {
                resultDiv.className = 'alert alert-success mt-3';
                resultDiv.innerHTML = `
                    <i class="fas fa-check-circle me-2"></i> ${data.message}
                    <div class="mt-2">
                        <strong>Room ID:</strong> ${data.data.room_id}<br>
                        <strong>Room Code:</strong> ${data.data.room_code}
                    </div>
                `;
                
                // Clear form
                document.getElementById('createRoomForm').reset();
                document.getElementById('passwordSection').style.display = 'none';
                
                setTimeout(() => {
                    const modal = bootstrap.Modal.getInstance(document.getElementById('createRoomModal'));
                    modal.hide();
                    loadRooms(); // Refresh rooms list
                }, 3000);
            } else {
                resultDiv.className = 'alert alert-danger mt-3';
                resultDiv.innerHTML = `<i class="fas fa-exclamation-triangle me-2"></i> ${data.message}`;
            }
        })
        .catch(error => {
            console.error('❌ Create room error:', error);
            const resultDiv = document.getElementById('createRoomResult');
            resultDiv.style.display = 'block';
            resultDiv.className = 'alert alert-danger mt-3';
            resultDiv.innerHTML = `<i class="fas fa-exclamation-triangle me-2"></i> Failed to create room: ${error.message}`;
        })
        .finally(() => {
            createBtn.disabled = false;
            createBtn.innerHTML = '<i class="fas fa-plus me-1"></i> Create Room';
        });
    }
    
    // Function to update room
    function updateRoom() {
        const form = document.getElementById('editRoomForm');
        if (!form.checkValidity()) {
            form.reportValidity();
            return;
        }
        const formData = new FormData(form);
        formData.set('admin_id', String(ADMIN_ID || 1));

        const clearProfile = document.getElementById('editClearRoomProfile');
        const profileInput = document.getElementById('editRoomProfile');
        if (profileInput && profileInput.files && profileInput.files.length > 0) {
            formData.delete('clear_room_profile');
        } else if (clearProfile && clearProfile.checked) {
            formData.set('clear_room_profile', 'true');
            formData.delete('room_profile');
        } else {
            formData.delete('clear_room_profile');
            formData.delete('room_profile');
        }
        
        const updateBtn = document.getElementById('confirmEditRoomBtn');
        updateBtn.disabled = true;
        updateBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Updating...';
        
        console.log('🔄 Starting room update...');
        
        fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ROOM_MANAGER}`, {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
            },
            body: formData
        })
        .then(response => {
            console.log('📥 Raw update room response:', response);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            console.log('✅ Parsed update room response:', data);
            const resultDiv = document.getElementById('editRoomResult');
            resultDiv.style.display = 'block';
            
            if (data.status === 'success') {
                resultDiv.className = 'alert alert-success mt-3';
                resultDiv.innerHTML = `<i class="fas fa-check-circle me-2"></i> ${data.message}`;
                
                setTimeout(() => {
                    const modal = bootstrap.Modal.getInstance(document.getElementById('editRoomModal'));
                    modal.hide();
                    loadRooms(); // Refresh rooms list
                }, 2000);
            } else {
                resultDiv.className = 'alert alert-danger mt-3';
                resultDiv.innerHTML = `<i class="fas fa-exclamation-triangle me-2"></i> ${data.message}`;
            }
        })
        .catch(error => {
            console.error('❌ Update room error:', error);
            const resultDiv = document.getElementById('editRoomResult');
            resultDiv.style.display = 'block';
            resultDiv.className = 'alert alert-danger mt-3';
            resultDiv.innerHTML = `<i class="fas fa-exclamation-triangle me-2"></i> Failed to update room: ${error.message}`;
        })
        .finally(() => {
            updateBtn.disabled = false;
            updateBtn.innerHTML = '<i class="fas fa-save me-1"></i> Update Room';
        });
    }
    
    // Function to add member to room
    function addMemberToRoom() {
        const formData = new FormData(document.getElementById('addMemberForm'));
        
        const addBtn = document.getElementById('confirmAddMemberBtn');
        addBtn.disabled = true;
        addBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Adding...';
        
        console.log('🔄 Starting add member...');
        
        fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ROOM_MANAGER}`, {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
            },
            body: formData
        })
        .then(response => {
            console.log('📥 Raw add member response:', response);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            console.log('✅ Parsed add member response:', data);
            
            if (data.status === 'success') {
                alert('User added to room successfully!');
                document.getElementById('addMemberUserId').value = '';
                // Refresh room users
                loadRoomUsers(currentRoomId);
                loadRooms(); // Refresh main rooms list
            } else {
                alert('Failed to add user: ' + data.message);
            }
        })
        .catch(error => {
            console.error('❌ Add member error:', error);
            alert('Failed to add user: ' + error.message);
        })
        .finally(() => {
            addBtn.disabled = false;
            addBtn.innerHTML = '<i class="fas fa-user-plus me-1"></i> Add User';
        });
    }
    
    // Function to remove user from seat
    function removeSeatUser() {
        const formData = new FormData(document.getElementById('removeSeatForm'));
        
        const removeBtn = document.getElementById('confirmRemoveSeatBtn');
        removeBtn.disabled = true;
        removeBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Removing...';
        
        console.log('🔄 Starting remove seat user...');
        
        fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ROOM_MANAGER}`, {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
            },
            body: formData
        })
        .then(response => {
            console.log('📥 Raw remove seat response:', response);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            console.log('✅ Parsed remove seat response:', data);
            
            if (data.status === 'success') {
                alert('User removed from seat successfully!');
                document.getElementById('removeSeatUserId').value = '';
                // Refresh room users
                loadRoomUsers(currentRoomId);
            } else {
                alert('Failed to remove user from seat: ' + data.message);
            }
        })
        .catch(error => {
            console.error('❌ Remove seat error:', error);
            alert('Failed to remove user from seat: ' + error.message);
        })
        .finally(() => {
            removeBtn.disabled = false;
            removeBtn.innerHTML = '<i class="fas fa-user-minus me-1"></i> Remove from Seat';
        });
    }
    
    // Function to delete room
    function deleteRoom() {
        if (!confirm('Are you sure you want to delete this room? This action cannot be undone!')) {
            return;
        }
        
        const formData = new FormData();
        formData.append('action', 'delete_room');
        formData.append('room_id', currentRoomId);
        formData.append('admin_id', 1);
        
        console.log('🔄 Starting room deletion...');
        
        fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ROOM_MANAGER}`, {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
            },
            body: formData
        })
        .then(response => {
            console.log('📥 Raw delete room response:', response);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            console.log('✅ Parsed delete room response:', data);
            
            if (data.status === 'success') {
                alert('Room deleted successfully!');
                const modal = bootstrap.Modal.getInstance(document.getElementById('roomDetailsModal'));
                modal.hide();
                loadRooms(); // Refresh rooms list
            } else {
                alert('Failed to delete room: ' + data.message);
            }
        })
        .catch(error => {
            console.error('❌ Delete room error:', error);
            alert('Failed to delete room: ' + error.message);
        });
    }
    
    // Function to search users
    function searchUsers() {
        const formData = new FormData(document.getElementById('searchUsersForm'));
        
        const searchBtn = document.getElementById('confirmSearchUsersBtn');
        searchBtn.disabled = true;
        searchBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Searching...';
        
        console.log('🔄 Starting user search...');
        
        fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ROOM_MANAGER}`, {
            method: 'POST',
            headers: {
                'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
            },
            body: formData
        })
        .then(response => {
            console.log('📥 Raw search users response:', response);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            console.log('✅ Parsed search users response:', data);
            const resultDiv = document.getElementById('searchUsersResult');
            resultDiv.style.display = 'block';
            
            if (data.status === 'success') {
                resultDiv.className = 'alert alert-success mt-3';
                resultDiv.innerHTML = `<i class="fas fa-check-circle me-2"></i> Found ${data.data.total_results} users`;
                displaySearchResults(data.data.users);
            } else {
                resultDiv.className = 'alert alert-danger mt-3';
                resultDiv.innerHTML = `<i class="fas fa-exclamation-triangle me-2"></i> ${data.message}`;
            }
        })
        .catch(error => {
            console.error('❌ Search users error:', error);
            const resultDiv = document.getElementById('searchUsersResult');
            resultDiv.style.display = 'block';
            resultDiv.className = 'alert alert-danger mt-3';
            resultDiv.innerHTML = `<i class="fas fa-exclamation-triangle me-2"></i> Failed to search users: ${error.message}`;
        })
        .finally(() => {
            searchBtn.disabled = false;
            searchBtn.innerHTML = '<i class="fas fa-search me-1"></i> Search Users';
        });
    }
    
    // Function to display search results
    function displaySearchResults(users) {
        const searchUsersTableBody = document.getElementById('searchUsersTableBody');
        
        if (!users || users.length === 0) {
            searchUsersTableBody.innerHTML = `
                <tr>
                    <td colspan="6" class="text-center text-muted">
                        <i class="fas fa-users-slash"></i> No users found.
                    </td>
                </tr>
            `;
            return;
        }
        
        let html = '';
        users.forEach((user) => {
            const createdAt = new Date(user.created_at);
            const formattedDate = createdAt.toLocaleDateString();
            
            html += `
                <tr>
                    <td><strong>${user.id}</strong></td>
                    <td>${user.username}</td>
                    <td>${user.name || '<span class="text-muted">N/A</span>'}</td>
                    <td>${user.email}</td>
                    <td>${user.country || '<span class="text-muted">N/A</span>'}</td>
                    <td><small class="text-muted">${formattedDate}</small></td>
                </tr>
            `;
        });
        
        searchUsersTableBody.innerHTML = html;
    }
});

// Global functions for button actions

// View room details
function viewRoomDetails(roomId) {
    currentRoomId = roomId;
    
    // Load room details
    const formData = new FormData();
    formData.append('action', 'get_room_details');
    formData.append('room_id', roomId);
    
    fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ROOM_MANAGER}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.status === 'success') {
            currentRoomDetails = data.data;
            displayRoomDetails(data.data);
            loadRoomUsers(roomId);
            loadRoomTransactions(roomId);
            loadRoomMessages(roomId);
            
            // Set form values
            document.getElementById('addMemberRoomId').value = roomId;
            document.getElementById('removeSeatRoomId').value = roomId;
            
            const roomDetailsModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('roomDetailsModal'));
            roomDetailsModal.show();
        } else {
            alert('Failed to load room details: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error loading room details:', error);
        alert('Failed to load room details: ' + error.message);
    });
}

// Display room details
function displayRoomDetails(roomData) {
    const roomDetailsInfo = document.getElementById('roomDetailsInfo');
    const createdAt = new Date(roomData.created_at);
    const updatedAt = new Date(roomData.updated_at);
    
    roomDetailsInfo.innerHTML = `
        <div class="row">
            <div class="col-md-6">
                <strong>Room ID:</strong> ${roomData.id}<br>
                <strong>Room Name:</strong> ${roomData.name}<br>
                <strong>Room Code:</strong> <code>${roomData.room_code}</code><br>
                <strong>Topic:</strong> ${roomData.topic || 'No topic'}
            </div>
            <div class="col-md-6">
                <strong>Creator:</strong> ${roomData.creator_name} (${roomData.creator_username})<br>
                <strong>Type:</strong> <span class="badge ${roomData.is_private == 1 ? 'bg-warning' : 'bg-success'}">${roomData.is_private == 1 ? 'Private' : 'Public'}</span><br>
                <strong>Status:</strong> <span class="badge ${roomData.status === 'open' ? 'bg-success' : 'bg-danger'}">${roomData.status}</span><br>
                <strong>Participants:</strong> ${roomData.participant_count}/${roomData.max_participants}
            </div>
        </div>
        <div class="row mt-2">
            <div class="col-md-6">
                <strong>Created:</strong> ${createdAt.toLocaleString()}
            </div>
            <div class="col-md-6">
                <strong>Updated:</strong> ${updatedAt.toLocaleString()}
            </div>
        </div>
        ${roomData.seats_info ? `
        <div class="row mt-2">
            <div class="col-md-12">
                <strong>Seats:</strong> ${roomData.seats_info.occupied_seats || 0}/${roomData.seats_info.total_seats || 0} occupied
            </div>
        </div>
        ` : ''}
    `;
    
    document.getElementById('roomDetailsModalLabel').textContent = `Room Details: ${roomData.name}`;
}

// Load room users
function loadRoomUsers(roomId) {
    const formData = new FormData();
    formData.append('action', 'get_room_users');
    formData.append('room_id', roomId);
    
    fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ROOM_MANAGER}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.status === 'success') {
            displayRoomUsers(data.data.users);
        } else {
            console.error('Failed to load room users:', data.message);
        }
    })
    .catch(error => {
        console.error('Error loading room users:', error);
    });
}

// Display room users
function displayRoomUsers(users) {
    const roomUsersTableBody = document.getElementById('roomUsersTableBody');
    
    if (!users || users.length === 0) {
        roomUsersTableBody.innerHTML = `
            <tr>
                <td colspan="8" class="text-center text-muted">
                    <i class="fas fa-users-slash"></i> No users in this room.
                </td>
            </tr>
        `;
        return;
    }
    
    let html = '';
    users.forEach((user) => {
        const joinedAt = new Date(user.joined_at);
        const formattedDate = joinedAt.toLocaleString();
        
        html += `
            <tr>
                <td>${user.user_id}</td>
                <td>${user.username}</td>
                <td>${user.name || '<span class="text-muted">N/A</span>'}</td>
                <td>${user.email}</td>
                <td>${user.seat_number || '<span class="text-muted">N/A</span>'}</td>
                <td>
                    <span class="badge ${user.is_host ? 'bg-success' : 'bg-secondary'}">
                        ${user.is_host ? 'Yes' : 'No'}
                    </span>
                </td>
                <td><small class="text-muted">${formattedDate}</small></td>
                <td>
                    <button class="btn btn-sm btn-outline-danger" onclick="removeUserFromRoom(${currentRoomId}, ${user.user_id})">
                        <i class="fas fa-user-minus"></i>
                    </button>
                </td>
            </tr>
        `;
    });
    
    roomUsersTableBody.innerHTML = html;
}

// Load room transactions
function loadRoomTransactions(roomId) {
    const formData = new FormData();
    formData.append('action', 'get_room_transactions');
    formData.append('room_id', roomId);
    
    fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ROOM_MANAGER}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.status === 'success') {
            displayRoomTransactions(data.data.transactions);
        } else {
            console.error('Failed to load room transactions:', data.message);
        }
    })
    .catch(error => {
        console.error('Error loading room transactions:', error);
    });
}

// Display room transactions
function displayRoomTransactions(transactions) {
    const roomTransactionsTableBody = document.getElementById('roomTransactionsTableBody');
    
    if (!transactions || transactions.length === 0) {
        roomTransactionsTableBody.innerHTML = `
            <tr>
                <td colspan="7" class="text-center text-muted">
                    <i class="fas fa-exchange-alt"></i> No transactions in this room.
                </td>
            </tr>
        `;
        return;
    }
    
    let html = '';
    transactions.forEach((transaction) => {
        const createdAt = new Date(transaction.created_at);
        const formattedDate = createdAt.toLocaleString();
        
        html += `
            <tr>
                <td>${transaction.id}</td>
                <td>${transaction.sender_name} (ID: ${transaction.sender_id})</td>
                <td>${transaction.receiver_name} (ID: ${transaction.receiver_id})</td>
                <td>${parseFloat(transaction.gold_coins_sent).toFixed(2)}</td>
                <td>${parseFloat(transaction.diamond_coins_received).toFixed(2)}</td>
                <td>
                    <span class="badge bg-info">
                        ${transaction.transaction_type}
                    </span>
                </td>
                <td><small class="text-muted">${formattedDate}</small></td>
            </tr>
        `;
    });
    
    roomTransactionsTableBody.innerHTML = html;
}

// Load room messages
function loadRoomMessages(roomId) {
    const body = document.getElementById('roomMessagesTableBody');
    if (!body) return;
    body.innerHTML = `
        <tr>
            <td colspan="5" class="text-center text-muted">
                <div class="spinner-border spinner-border-sm me-1" role="status"></div> Loading messages...
            </td>
        </tr>
    `;

    const formData = new FormData();
    formData.append('action', 'get_room_messages');
    formData.append('room_id', roomId);
    formData.append('limit', '100');

    fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ROOM_MANAGER}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.status === 'success') {
            displayRoomMessages(data.data.messages);
        } else {
            body.innerHTML = `<tr><td colspan="5" class="text-danger">${data.message || 'Failed to load messages'}</td></tr>`;
        }
    })
    .catch(error => {
        body.innerHTML = `<tr><td colspan="5" class="text-danger">${error.message}</td></tr>`;
    });
}

function displayRoomMessages(messages) {
    const body = document.getElementById('roomMessagesTableBody');
    if (!body) return;
    if (!messages || messages.length === 0) {
        body.innerHTML = `
            <tr>
                <td colspan="5" class="text-center text-muted">
                    <i class="fas fa-comments"></i> No chat messages in this room.
                </td>
            </tr>
        `;
        return;
    }

    body.innerHTML = messages.map((message) => {
        const createdAt = message.created_at ? new Date(message.created_at).toLocaleString() : 'N/A';
        const userName = message.name || message.username || 'Unknown';
        return `
            <tr>
                <td>${message.id}</td>
                <td>${message.user_id}</td>
                <td>${userName}</td>
                <td style="white-space: normal; max-width: 520px;">${message.message || ''}</td>
                <td><small class="text-muted">${createdAt}</small></td>
            </tr>
        `;
    }).join('');
}

function resolveRoomProfileUrl(path) {
    if (!path) {
        return `${API_CONFIG.BASE_URL}/logo.png`;
    }
    if (String(path).startsWith('http://') || String(path).startsWith('https://')) {
        return path;
    }
    return `${API_CONFIG.BASE_URL}/${String(path).replace(/^\/+/, '')}`;
}

function escapeRoomHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (character) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    }[character]));
}

function roomActionSvg(type) {
    const icons = {
        ban: '<svg class="room-action-icon" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M16 8A8 8 0 1 1 0 8a8 8 0 0 1 16 0zM3.416 2.709a6.5 6.5 0 0 0 8.875 9.875L3.416 2.709zm9.168 10.582A6.5 6.5 0 0 0 3.709 3.416l8.875 9.875z"/></svg>',
        unban: '<svg class="room-action-icon" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M8 3a5 5 0 1 1-4.546 2.914.5.5 0 1 0-.908-.418A6 6 0 1 0 8 2v1z"/><path d="M8 4.466V.534a.25.25 0 0 0-.41-.192L5.23 2.308a.25.25 0 0 0 0 .384l2.36 1.966A.25.25 0 0 0 8 4.466z"/></svg>',
        pencil: '<svg class="room-action-icon" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M12.146.146a.5.5 0 0 1 .708 0l3 3a.5.5 0 0 1 0 .708L5.207 14.5H2v-3.207L12.146.146zM11.207 2 3 10.207V12h1.793L13 3.793 11.207 2z"/></svg>'
    };
    return icons[type] || '';
}

function renderRoomDpCell(room) {
    const hasProfile = Boolean(room.room_profile_url || room.room_profile);
    const isDpBanned = Number(room.is_room_dp_banned) === 1;
    const imageUrl = resolveRoomProfileUrl(room.room_profile_url || room.room_profile);
    const roomName = escapeRoomHtml(room.name || `Room ${room.id}`);
    const disabled = hasProfile && !isDpBanned ? '' : 'disabled';
    const banId = Number(room.room_dp_ban_id || 0);
    const moderationButton = isDpBanned
        ? `<button type="button" class="btn btn-outline-success room-dp-action-btn" title="Lift room DP ban" aria-label="Lift room DP ban" onclick="unbanRoomDp(${banId}, ${Number(room.id)})">
               ${roomActionSvg('unban')}<span>Lift Ban</span>
           </button>`
        : `<button type="button" class="btn btn-outline-danger room-dp-action-btn" title="Ban DP" aria-label="Ban DP" ${disabled} onclick="openBanRoomDp(${Number(room.id)})">
               ${roomActionSvg('ban')}<span>Ban DP</span>
           </button>`;
    return `
        <div class="room-dp-cell">
            <img class="room-dp-thumbnail" src="${escapeRoomHtml(imageUrl)}" alt="${roomName} room picture" loading="lazy"
                 onerror="this.onerror=null;this.src='${API_CONFIG.BASE_URL}/logo.png'">
            <div class="btn-group btn-group-sm room-dp-actions" role="group" aria-label="Room picture actions">
                ${moderationButton}
                <button type="button" class="btn btn-outline-warning room-dp-action-btn" title="Edit room" aria-label="Edit room name and DP" onclick="editRoomModal(${Number(room.id)})">
                    ${roomActionSvg('pencil')}<span>Edit</span>
                </button>
            </div>
            ${isDpBanned ? `<span class="badge bg-danger mt-1" title="${escapeRoomHtml(room.room_dp_ban_reason || 'Room DP banned')}"><i class="fas fa-image me-1"></i>DP Banned</span>` : ''}
        </div>
    `;
}

function roomManagerRequest(formData) {
    if (!formData.has('admin_id')) {
        formData.append('admin_id', String(ADMIN_ID || 0));
    }
    return fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ROOM_MANAGER}`, {
        method: 'POST',
        headers: { 'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}` },
        body: formData
    }).then(async (response) => {
        const data = await response.json();
        if (!response.ok || data.status !== 'success') {
            throw new Error(data.message || `Request failed with status ${response.status}`);
        }
        return data;
    });
}

function openBanRoomDp(roomId) {
    const formData = new FormData();
    formData.append('action', 'get_room_details');
    formData.append('room_id', String(roomId));
    roomManagerRequest(formData)
        .then((data) => {
            const room = data.data;
            if (!room.room_profile) {
                throw new Error('This room does not have a picture to ban');
            }
            document.getElementById('banRoomDpRoomId').value = room.id;
            document.getElementById('banRoomDpReason').value = '';
            const result = document.getElementById('banRoomDpResult');
            result.style.display = 'none';
            document.getElementById('banRoomDpInfo').innerHTML = `
                <img class="room-dp-thumbnail" src="${escapeRoomHtml(resolveRoomProfileUrl(room.room_profile))}" alt="Current room picture">
                <div><strong>${escapeRoomHtml(room.name)}</strong><br><small class="text-muted">Room ID: ${Number(room.id)}</small></div>
            `;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('banRoomDpModal')).show();
        })
        .catch((error) => window.alert(`Cannot ban room DP: ${error.message}`));
}

function confirmBanRoomDp() {
    const roomId = Number(document.getElementById('banRoomDpRoomId').value || 0);
    const reason = document.getElementById('banRoomDpReason').value.trim();
    const result = document.getElementById('banRoomDpResult');
    const button = document.getElementById('confirmBanRoomDpBtn');
    if (!reason || reason.length > 500) {
        result.className = 'alert alert-danger mt-3';
        result.textContent = 'A ban reason of up to 500 characters is required.';
        result.style.display = 'block';
        return;
    }

    const formData = new FormData();
    formData.append('action', 'ban_room_profile');
    formData.append('room_id', String(roomId));
    formData.append('reason', reason);
    button.disabled = true;
    button.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Banning...';
    roomManagerRequest(formData)
        .then((data) => {
            result.className = 'alert alert-success mt-3';
            result.textContent = data.message;
            result.style.display = 'block';
            updateRoomDpInDom(roomId, true, reason, data.ban_id);
            setTimeout(() => {
                const modal = bootstrap.Modal.getInstance(document.getElementById('banRoomDpModal'));
                if (modal) modal.hide();
                loadBannedRoomDps();
            }, 600);
            if (typeof window.loadRooms === 'function') window.loadRooms(false, true);
        })
        .catch((error) => {
            result.className = 'alert alert-danger mt-3';
            result.textContent = error.message;
            result.style.display = 'block';
        })
        .finally(() => {
            button.disabled = false;
            button.innerHTML = '<i class="fas fa-ban me-1"></i> Ban DP';
        });
}

function loadBannedRoomDps() {
    const body = document.getElementById('bannedRoomDpsTableBody');
    body.innerHTML = '<tr><td colspan="8" class="text-center"><div class="spinner-border spinner-border-sm text-primary" role="status"></div> Loading...</td></tr>';
    const formData = new FormData();
    formData.append('action', 'list_banned_room_profiles');
    formData.append('limit', '200');
    roomManagerRequest(formData)
        .then((data) => {
            const bans = data.data?.bans || [];
            if (!bans.length) {
                body.innerHTML = '<tr><td colspan="8" class="text-center text-muted">No room DPs have been banned.</td></tr>';
                return;
            }
            body.innerHTML = bans.map((ban) => {
                const active = Number(ban.is_active) === 1;
                const owner = ban.creator_name || ban.creator_username || 'Unknown';
                const hash = String(ban.image_sha256 || '');
                return `
                    <tr>
                        <td>${ban.source_room_id ? `#${Number(ban.source_room_id)}` : 'N/A'}</td>
                        <td>${escapeRoomHtml(owner)}${ban.source_creator_id ? `<br><small class="text-muted">ID: ${Number(ban.source_creator_id)}</small>` : ''}</td>
                        <td><code class="room-dp-hash" title="${escapeRoomHtml(hash)}">${escapeRoomHtml(hash.slice(0, 12))}…</code></td>
                        <td class="text-wrap">${escapeRoomHtml(ban.reason || '')}</td>
                        <td>${escapeRoomHtml(ban.banned_by_admin_name || `Admin #${Number(ban.banned_by_admin_id || 0)}`)}</td>
                        <td><small>${ban.banned_at ? escapeRoomHtml(new Date(ban.banned_at).toLocaleString()) : 'N/A'}</small></td>
                        <td><span class="badge ${active ? 'bg-danger' : 'bg-secondary'}">${active ? 'Active' : 'Unbanned'}</span></td>
                        <td>${active ? `<button type="button" class="btn btn-sm btn-outline-success" onclick="unbanRoomDp(${Number(ban.id)})"><i class="fas fa-undo me-1"></i>Unban</button>` : '<span class="text-muted">—</span>'}</td>
                    </tr>`;
            }).join('');
        })
        .catch((error) => {
            body.innerHTML = `<tr><td colspan="8" class="text-center text-danger">${escapeRoomHtml(error.message)}</td></tr>`;
        });
}

function updateRoomDpInDom(roomId, isBanned, reason = '', banId = 0) {
    const cached = window.roomsCache?.get(Number(roomId));
    if (cached) {
        cached.is_room_dp_banned = isBanned ? 1 : 0;
        cached.room_dp_ban_reason = isBanned ? reason : null;
        cached.room_dp_ban_id = isBanned ? banId : null;
        if (isBanned) {
            cached.room_profile = 'logo.png';
            cached.room_profile_url = resolveRoomProfileUrl('logo.png');
        }
    }
    const cell = document.getElementById(`room-dp-cell-${roomId}`);
    if (cell && cached) {
        cell.innerHTML = renderRoomDpCell(cached);
    }
}

function updateRoomDpBanState(isBanned, reason = '', banId = 0, roomId = 0) {
    const badge = document.getElementById('editRoomDpStatusBadge');
    const reasonText = document.getElementById('editRoomDpBanReasonText');
    const profileInput = document.getElementById('editRoomProfile');
    const clearWrapper = document.getElementById('editClearRoomProfileWrapper');
    const clearProfile = document.getElementById('editClearRoomProfile');
    const profileHelp = document.getElementById('editRoomProfileHelp');
    const unbanSection = document.getElementById('editRoomDpUnbanSection');
    const unbanBtn = document.getElementById('editRoomDpUnbanBtn');

    if (isBanned) {
        if (badge) badge.style.display = 'block';
        if (reasonText) reasonText.textContent = reason ? `Reason: ${reason}` : '';
        if (profileInput) {
            profileInput.value = '';
            profileInput.disabled = true;
        }
        if (clearWrapper) clearWrapper.style.display = 'none';
        if (clearProfile) {
            clearProfile.checked = false;
            clearProfile.disabled = true;
        }
        if (profileHelp) {
            profileHelp.className = 'form-text text-danger';
            profileHelp.innerHTML = `<i class="fas fa-exclamation-triangle me-1"></i>Room DP changes are locked while DP ban is active${reason ? `: ${escapeRoomHtml(reason)}` : '.'} Lift the DP ban first to allow changes.`;
        }
        if (unbanSection) unbanSection.style.display = 'block';
        if (unbanBtn) {
            unbanBtn.disabled = false;
            unbanBtn.innerHTML = '<i class="fas fa-check-circle me-1"></i> Lift Room DP Ban';
            unbanBtn.onclick = function() {
                unbanRoomDp(banId, roomId, function() {
                    updateRoomDpBanState(false, '', 0, roomId);
                    const preview = document.getElementById('editRoomProfilePreview');
                    if (preview) preview.src = `${API_CONFIG.BASE_URL}/logo.png`;
                    const res = document.getElementById('editRoomResult');
                    if (res) {
                        res.className = 'alert alert-success mt-3';
                        res.innerHTML = '<i class="fas fa-check-circle me-1"></i> Room DP ban lifted! You can now upload a new picture.';
                        res.style.display = 'block';
                    }
                });
            };
        }
    } else {
        if (badge) badge.style.display = 'none';
        if (reasonText) reasonText.textContent = '';
        if (profileInput) profileInput.disabled = false;
        if (clearWrapper) clearWrapper.style.display = 'block';
        if (clearProfile) clearProfile.disabled = false;
        if (profileHelp) {
            profileHelp.className = 'form-text text-muted';
            profileHelp.textContent = 'Upload a new image to replace an inappropriate room picture (max 5MB).';
        }
        if (unbanSection) unbanSection.style.display = 'none';
    }
}

function unbanRoomDp(banId, roomId = 0, onSuccess = null) {
    const validBanId = Number.isInteger(Number(banId)) && Number(banId) > 0 ? Number(banId) : 0;
    const validRoomId = Number.isInteger(Number(roomId)) && Number(roomId) > 0 ? Number(roomId) : 0;
    if (validBanId <= 0 && validRoomId <= 0) {
        window.alert('Cannot lift this room DP ban: invalid ban or room ID.');
        return;
    }
    if (!window.confirm('Lift this room DP ban? Affected rooms will be allowed to upload a new picture again.')) {
        return;
    }

    const unbanBtn = document.getElementById('editRoomDpUnbanBtn');
    if (unbanBtn) {
        unbanBtn.disabled = true;
        unbanBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Lifting Ban...';
    }

    const formData = new FormData();
    formData.append('action', 'unban_room_profile');
    if (validBanId > 0) {
        formData.append('ban_id', String(validBanId));
    }
    if (validRoomId > 0) {
        formData.append('room_id', String(validRoomId));
    }
    formData.append('admin_id', String(window.ADMIN_ID || 1));

    roomManagerRequest(formData)
        .then((data) => {
            // Real-time DOM update immediately:
            if (validRoomId > 0) {
                updateRoomDpInDom(validRoomId, false);
            }
            if (typeof onSuccess === 'function') {
                onSuccess(data);
            }
            loadBannedRoomDps();
            if (typeof window.loadRooms === 'function') {
                window.loadRooms(false, true); // Silent background sync without table wipe
            }
        })
        .catch((error) => {
            window.alert(`Failed to lift room DP ban: ${error.message}`);
            if (unbanBtn) {
                unbanBtn.disabled = false;
                unbanBtn.innerHTML = '<i class="fas fa-check-circle me-1"></i> Lift Room DP Ban';
            }
        });
}

document.addEventListener('DOMContentLoaded', function() {
    // Global fix for stray Bootstrap dark overlays / modal backdrops
    document.addEventListener('hidden.bs.modal', function () {
        setTimeout(function() {
            if (!document.querySelector('.modal.show')) {
                document.querySelectorAll('.modal-backdrop').forEach(el => el.remove());
                document.body.classList.remove('modal-open');
                document.body.style.removeProperty('padding-right');
                document.body.style.removeProperty('overflow');
            }
        }, 120);
    });

    document.getElementById('confirmBanRoomDpBtn')?.addEventListener('click', confirmBanRoomDp);
    document.getElementById('viewBannedRoomDpsBtn')?.addEventListener('click', function() {
        bootstrap.Modal.getOrCreateInstance(document.getElementById('bannedRoomDpsModal')).show();
        loadBannedRoomDps();
    });
    document.getElementById('refreshBannedRoomDpsBtn')?.addEventListener('click', loadBannedRoomDps);
});

function populateEditRoomModal(room) {
    currentRoomId = Number(room.id);
    document.getElementById('editRoomModalLabel').textContent = `Edit Room: ${room.name || 'Room ' + room.id}`;
    document.getElementById('editRoomInfo').innerHTML = `
        <strong>Room ID:</strong> ${room.id}<br>
        <strong>Room Code:</strong> <code>${escapeRoomHtml(room.room_code || '')}</code><br>
        <strong>Current Status:</strong> <span class="badge ${room.status === 'open' ? 'bg-success' : 'bg-danger'}">${room.status || 'open'}</span>
    `;
    
    document.getElementById('editRoomId').value = room.id;
    document.getElementById('editAdminId').value = ADMIN_ID || 1;
    document.getElementById('editRoomName').value = room.name || '';
    document.getElementById('editRoomTopic').value = room.topic || '';
    document.getElementById('editRoomType').value = room.is_private ?? '0';
    document.getElementById('editMaxParticipants').value = room.max_participants || 50;
    document.getElementById('editRoomStatus').value = room.status || 'open';
    document.getElementById('editRoomIsPin').checked = (Number(room.is_pin) === 1);

    const preview = document.getElementById('editRoomProfilePreview');
    if (preview) {
        preview.src = resolveRoomProfileUrl(room.room_profile_url || room.room_profile);
        preview.onerror = function() {
            this.onerror = null;
            this.src = `${API_CONFIG.BASE_URL}/logo.png`;
        };
    }
    updateRoomDpBanState(
        Number(room.is_room_dp_banned) === 1,
        room.room_dp_ban_reason || '',
        Number(room.room_dp_ban_id || 0),
        Number(room.id)
    );

    document.getElementById('editPasswordSection').style.display = (Number(room.is_private) === 1) ? 'block' : 'none';
    document.getElementById('editRoomResult').style.display = 'none';
}

// Edit room modal with instant loading
function editRoomModal(roomId) {
    currentRoomId = Number(roomId);
    
    // Check if room is cached in memory for 0ms instant display:
    const cachedRoom = window.roomsCache?.get(currentRoomId);
    if (cachedRoom) {
        populateEditRoomModal(cachedRoom);
        bootstrap.Modal.getOrCreateInstance(document.getElementById('editRoomModal')).show();
    }
    
    // Fetch latest fresh details in background
    const formData = new FormData();
    formData.append('action', 'get_room_details');
    formData.append('room_id', String(roomId));
    
    fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ROOM_MANAGER}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.status === 'success' && data.data) {
            const freshRoom = data.data;
            if (window.roomsCache) window.roomsCache.set(Number(freshRoom.id), freshRoom);
            populateEditRoomModal(freshRoom);
            if (!cachedRoom) {
                bootstrap.Modal.getOrCreateInstance(document.getElementById('editRoomModal')).show();
            }
        } else if (!cachedRoom) {
            alert('Failed to load room details: ' + (data.message || 'Unknown error'));
        }
    })
    .catch(error => {
        if (!cachedRoom) {
            console.error('Error loading room details:', error);
            alert('Failed to load room details: ' + error.message);
        }
    });
}

// Remove user from room
function removeUserFromRoom(roomId, userId) {
    if (!confirm('Are you sure you want to remove this user from the room?')) {
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'remove_member');
    formData.append('room_id', roomId);
    formData.append('target_user_id', userId);
    formData.append('admin_id', 1);
    
    fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ROOM_MANAGER}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.status === 'success') {
            alert('User removed from room successfully!');
            loadRoomUsers(roomId); // Refresh room users
            loadRooms(); // Refresh main rooms list
        } else {
            alert('Failed to remove user: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error removing user:', error);
        alert('Failed to remove user: ' + error.message);
    });
}
// Enhanced delete room prompt with confirmation modal
function deleteRoomPrompt(roomId) {
    currentRoomId = roomId;
    
    // Load room details for confirmation
    const formData = new FormData();
    formData.append('action', 'get_room_details');
    formData.append('room_id', roomId);
    
    fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ROOM_MANAGER}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.status === 'success') {
            const room = data.data;
            
            // Populate delete confirmation modal
            document.getElementById('deleteRoomInfo').innerHTML = `
                <strong>Room ID:</strong> ${room.id}<br>
                <strong>Room Name:</strong> ${room.name}<br>
                <strong>Room Code:</strong> <code>${room.room_code}</code><br>
                <strong>Participants:</strong> ${room.participant_count} users<br>
                <strong>Created:</strong> ${new Date(room.created_at).toLocaleString()}
            `;
            
            // Reset confirmation input
            document.getElementById('confirmDeleteInput').value = '';
            document.getElementById('confirmDeleteRoomBtn').disabled = true;
            document.getElementById('deleteRoomResult').style.display = 'none';
            
            // Show modal
            const deleteConfirmModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('deleteConfirmModal'));
            deleteConfirmModal.show();
        } else {
            alert('Failed to load room details: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error loading room details:', error);
        alert('Failed to load room details: ' + error.message);
    });
}

// Enhanced delete room function
function deleteRoom() {
    const confirmInput = document.getElementById('confirmDeleteInput').value;
    
    if (confirmInput !== 'DELETE') {
        alert('Please type "DELETE" exactly to confirm deletion.');
        return;
    }
    
    const deleteBtn = document.getElementById('confirmDeleteRoomBtn');
    const resultDiv = document.getElementById('deleteRoomResult');
    
    deleteBtn.disabled = true;
    deleteBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Deleting...';
    
    const formData = new FormData();
    formData.append('action', 'delete_room');
    formData.append('room_id', currentRoomId);
    formData.append('admin_id', 1);
    
    console.log('🔄 Starting enhanced room deletion...');
    
    fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ROOM_MANAGER}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => {
        console.log('📥 Raw delete room response:', response);
        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        return response.json();
    })
    .then(data => {
        console.log('✅ Parsed delete room response:', data);
        resultDiv.style.display = 'block';
        
        if (data.status === 'success') {
            resultDiv.className = 'alert alert-success';
            resultDiv.innerHTML = `
                <i class="fas fa-check-circle me-2"></i> ${data.message}
                <div class="mt-2">
                    <strong>Room ID ${currentRoomId} has been permanently deleted.</strong>
                </div>
            `;
            
            // Close modals and refresh data
            setTimeout(() => {
                const deleteModal = bootstrap.Modal.getInstance(document.getElementById('deleteConfirmModal'));
                deleteModal.hide();
                
                // Also close room details modal if open
                const roomDetailsModal = document.getElementById('roomDetailsModal');
                if (roomDetailsModal) {
                    const roomModalInstance = bootstrap.Modal.getInstance(roomDetailsModal);
                    if (roomModalInstance) roomModalInstance.hide();
                }
                
                loadRooms(); // Refresh main rooms list
            }, 2000);
        } else {
            resultDiv.className = 'alert alert-danger';
            resultDiv.innerHTML = `
                <i class="fas fa-exclamation-triangle me-2"></i> ${data.message}
                <div class="mt-2">
                    <strong>Room deletion failed!</strong>
                </div>
            `;
            
            deleteBtn.disabled = false;
            deleteBtn.innerHTML = '<i class="fas fa-trash me-1"></i> Delete Room Permanently';
        }
    })
    .catch(error => {
        console.error('❌ Delete room error:', error);
        resultDiv.style.display = 'block';
        resultDiv.className = 'alert alert-danger';
        resultDiv.innerHTML = `
            <i class="fas fa-exclamation-triangle me-2"></i> Failed to delete room: ${error.message}
            <div class="mt-2">
                <strong>Please try again or check the console for details.</strong>
            </div>
        `;
        
        deleteBtn.disabled = false;
        deleteBtn.innerHTML = '<i class="fas fa-trash me-1"></i> Delete Room Permanently';
    });
}

// Add event listener for confirmation input
document.addEventListener('DOMContentLoaded', function() {
    const confirmDeleteInput = document.getElementById('confirmDeleteInput');
    const confirmDeleteBtn = document.getElementById('confirmDeleteRoomBtn');
    
    if (confirmDeleteInput) {
        confirmDeleteInput.addEventListener('input', function() {
            confirmDeleteBtn.disabled = this.value !== 'DELETE';
        });
    }
    
    if (confirmDeleteBtn) {
        confirmDeleteBtn.addEventListener('click', deleteRoom);
    }
});
// View all users button
document.getElementById('viewAllUsersBtn').addEventListener('click', function() {
    const allUsersModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('allUsersModal'));
    allUsersModal.show();
    loadAllUsers();
});

// Assign to seat button
document.getElementById('assignToSeatBtn').addEventListener('click', function() {
    document.getElementById('assignSeatRoomId').value = currentRoomId;
    document.getElementById('assignSeatUserId').value = '';
    document.getElementById('assignSeatNumber').innerHTML = '<option value="">Select a seat...</option>';
    
    const assignSeatModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('assignSeatModal'));
    assignSeatModal.show();
    
    loadAvailableSeats(currentRoomId);
});

// Load available seats button
document.getElementById('loadAvailableSeatsBtn').addEventListener('click', function() {
    loadAvailableSeats(currentRoomId);
});

// Confirm assign seat
document.getElementById('confirmAssignSeatBtn').addEventListener('click', assignUserToSeat);

// Search all users
document.getElementById('searchAllUsersBtn').addEventListener('click', function() {
    const searchTerm = document.getElementById('searchAllUsers').value.toLowerCase();
    filterAllUsers(searchTerm);
});

// Refresh all users
document.getElementById('refreshAllUsersBtn').addEventListener('click', loadAllUsers);

// Function to load all users
function loadAllUsers() {
    const formData = new FormData();
    formData.append('action', 'get_all_users');
    formData.append('admin_id', ADMIN_ID);
    formData.append('limit', 200);
    
    const allUsersTableBody = document.getElementById('allUsersTableBody');
    allUsersTableBody.innerHTML = `
        <tr>
            <td colspan="9" class="text-center">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <p class="mt-2">Loading users...</p>
            </td>
        </tr>
    `;
    
    fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ROOM_MANAGER}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.status === 'success') {
            displayAllUsers(data.data.users);
        } else {
            throw new Error(data.message);
        }
    })
    .catch(error => {
        console.error('Error loading all users:', error);
        allUsersTableBody.innerHTML = `
            <tr>
                <td colspan="9" class="text-center text-danger">
                    <i class="fas fa-exclamation-triangle"></i> 
                    Failed to load users: ${error.message}
                </td>
            </tr>
        `;
    });
}

// Function to display all users
function displayAllUsers(users) {
    const allUsersTableBody = document.getElementById('allUsersTableBody');
    
    if (!users || users.length === 0) {
        allUsersTableBody.innerHTML = `
            <tr>
                <td colspan="9" class="text-center text-muted">
                    <i class="fas fa-users-slash"></i> No users found.
                </td>
            </tr>
        `;
        return;
    }
    
    let html = '';
    users.forEach((user) => {
        const createdAt = new Date(user.created_at);
        const formattedDate = createdAt.toLocaleDateString();
        
        html += `
            <tr>
                <td><strong>${user.id}</strong></td>
                <td>${user.username}</td>
                <td>${user.name || '<span class="text-muted">N/A</span>'}</td>
                <td>${user.email}</td>
                <td>${user.country || '<span class="text-muted">N/A</span>'}</td>
                <td>
                    <span class="badge bg-primary">${user.room_count || 0}</span>
                </td>
                <td>
                    <span class="badge bg-info">${user.seat_count || 0}</span>
                </td>
                <td><small class="text-muted">${formattedDate}</small></td>
<td>
    <div class="btn-group btn-group-sm">

        <!-- Add to Room -->
        <button class="btn btn-outline-success" onclick="quickAddToRoom(${user.id})" title="Add to Current Room">
            <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="currentColor" viewBox="0 0 16 16">
                <path d="M8 4a.5.5 0 0 1 .5.5V7.5H11.5a.5.5 0 0 1 0 1H8.5V11.5a.5.5 0 0 1-1 0V8.5H4.5a.5.5 0 0 1 0-1H7.5V4.5A.5.5 0 0 1 8 4z"/>
            </svg>
        </button>

        <!-- View User -->
        <button class="btn btn-outline-info" onclick="viewUserDetails(${user.id})" title="View Details">
            <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="currentColor" viewBox="0 0 16 16">
                <path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8z"/>
                <path d="M8 5.5a2.5 2.5 0 1 1 0 5 2.5 2.5 0 0 1 0-5z"/>
            </svg>
        </button>

    </div>
</td>

            </tr>
        `;
    });
    
    allUsersTableBody.innerHTML = html;
}

// Function to filter all users
function filterAllUsers(searchTerm) {
    const rows = document.querySelectorAll('#allUsersTableBody tr');
    
    rows.forEach(row => {
        const text = row.textContent.toLowerCase();
        if (text.includes(searchTerm)) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}

// Function to load available seats
function loadAvailableSeats(roomId) {
    const formData = new FormData();
    formData.append('action', 'get_available_seats');
    formData.append('room_id', roomId);
    
    const seatsGrid = document.getElementById('seatsGrid');
    const seatSelect = document.getElementById('assignSeatNumber');
    
    seatsGrid.innerHTML = '<div class="col-12 text-center"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div></div>';
    seatSelect.innerHTML = '<option value="">Loading seats...</option>';
    
    fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ROOM_MANAGER}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.status === 'success') {
            displayAvailableSeats(data.data.seats);
            populateSeatSelect(data.data.seats);
        } else {
            throw new Error(data.message);
        }
    })
    .catch(error => {
        console.error('Error loading available seats:', error);
        seatsGrid.innerHTML = `<div class="col-12 text-center text-danger">Failed to load seats: ${error.message}</div>`;
        seatSelect.innerHTML = '<option value="">Error loading seats</option>';
    });
}
// Function to show room members modal
function showRoomMembersModal(roomId) {
    currentRoomId = roomId;
    
    const roomMembersModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('roomMembersModal'));
    roomMembersModal.show();
    
    // Load room members
    loadRoomMembers(roomId);
}
// Function to display available seats
function displayAvailableSeats(seats) {
    const seatsGrid = document.getElementById('seatsGrid');
    
    if (!seats || seats.length === 0) {
        seatsGrid.innerHTML = '<div class="col-12 text-center text-muted">No seats available</div>';
        return;
    }
    
    let html = '';
    seats.forEach((seat) => {
        const isOccupied = seat.is_occupied == 1;
        const userName = seat.username || 'Available';
        
        html += `
            <div class="col-md-3 mb-3">
                <div class="card ${isOccupied ? 'border-danger' : 'border-success'}">
                    <div class="card-body text-center p-2">
                        <h6 class="card-title mb-1">Seat ${seat.seat_number}</h6>
                        <p class="card-text mb-1 small">
                            <span class="badge ${isOccupied ? 'bg-danger' : 'bg-success'}">
                                ${isOccupied ? 'Occupied' : 'Available'}
                            </span>
                        </p>
                        <p class="card-text small text-muted mb-0">
                            ${userName}
                        </p>
                    </div>
                </div>
            </div>
        `;
    });
    
    seatsGrid.innerHTML = html;
}

// Function to populate seat select
function populateSeatSelect(seats) {
    const seatSelect = document.getElementById('assignSeatNumber');
    
    seatSelect.innerHTML = '<option value="">Select a seat...</option>';
    
    if (!seats || seats.length === 0) {
        seatSelect.innerHTML += '<option value="" disabled>No seats available</option>';
        return;
    }
    
    seats.forEach((seat) => {
        if (seat.is_occupied == 0) {
            seatSelect.innerHTML += `<option value="${seat.seat_number}">Seat ${seat.seat_number} (Available)</option>`;
        }
    });
}

// Function to assign user to seat
function assignUserToSeat() {
    const formData = new FormData(document.getElementById('assignSeatForm'));
    
    const assignBtn = document.getElementById('confirmAssignSeatBtn');
    assignBtn.disabled = true;
    assignBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Assigning...';
    
    const resultDiv = document.getElementById('assignSeatResult');
    resultDiv.style.display = 'none';
    
    fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ROOM_MANAGER}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        resultDiv.style.display = 'block';
        
        if (data.status === 'success') {
            resultDiv.className = 'alert alert-success mt-3';
            resultDiv.innerHTML = `<i class="fas fa-check-circle me-2"></i> ${data.message}`;
            
            // Clear form
            document.getElementById('assignSeatUserId').value = '';
            document.getElementById('assignSeatNumber').selectedIndex = 0;
            
            // Refresh seats and room users
            loadAvailableSeats(currentRoomId);
            loadRoomUsers(currentRoomId);
            
            setTimeout(() => {
                resultDiv.style.display = 'none';
            }, 3000);
        } else {
            resultDiv.className = 'alert alert-danger mt-3';
            resultDiv.innerHTML = `<i class="fas fa-exclamation-triangle me-2"></i> ${data.message}`;
        }
    })
    .catch(error => {
        console.error('Error assigning seat:', error);
        resultDiv.style.display = 'block';
        resultDiv.className = 'alert alert-danger mt-3';
        resultDiv.innerHTML = `<i class="fas fa-exclamation-triangle me-2"></i> Failed to assign seat: ${error.message}`;
    })
    .finally(() => {
        assignBtn.disabled = false;
        assignBtn.innerHTML = '<i class="fas fa-chair me-1"></i> Assign to Seat';
    });
}

// Quick add user to current room
function quickAddToRoom(userId) {
    if (!currentRoomId) {
        alert('Please open a room first to add users.');
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'add_member');
    formData.append('room_id', currentRoomId);
    formData.append('target_user_id', userId);
    formData.append('admin_id', 1);
    
    fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ROOM_MANAGER}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.status === 'success') {
            alert('User added to room successfully!');
            loadRoomUsers(currentRoomId);
            loadAllUsers(); // Refresh all users list
        } else {
            alert('Failed to add user: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error adding user to room:', error);
        alert('Failed to add user: ' + error.message);
    });
}

// View user details (placeholder function)
function viewUserDetails(userId) {
    alert(`User ID: ${userId}\nThis would show detailed user information.`);
}

// Toggle pin/unpin for a room
function togglePinRoom(roomId, pinStatus) {
    const formData = new FormData();
    formData.append('action', 'update_room');
    formData.append('room_id', roomId);
    formData.append('is_pin', pinStatus);
    formData.append('admin_id', ADMIN_ID);

    fetch(`${API_CONFIG.BASE_URL}${API_CONFIG.ENDPOINTS.ROOM_MANAGER}`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.status === 'success') {
            const msg = pinStatus == 'true' || pinStatus === true ? 'Room pinned successfully!' : 'Room unpinned successfully!';
            alert(msg);
            if (typeof window.loadRooms === 'function') {
                window.loadRooms();
            }
        } else {
            alert('Failed to update pin status: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error toggling pin:', error);
        alert('Failed to update pin status: ' + error.message);
    });
}

// Room User Management Functions

// Function to show add member modal
function showAddMemberModal(roomId) {
    currentRoomId = roomId;
    
    const addMemberModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('addMemberModal'));
    addMemberModal.show();
    
    // Load available users for this room
    loadAvailableUsers(roomId);
}

// Function to load available users (users not in the room)
function loadAvailableUsers(roomId) {
    const formData = new FormData();
    formData.append('action', 'get_all_users');
    formData.append('room_id', roomId);
    
    const availableUsersTable = document.getElementById('availableUsersTable');
    availableUsersTable.innerHTML = `
        <tr>
            <td colspan="5" class="text-center">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <p class="mt-2">Loading available users...</p>
            </td>
        </tr>
    `;
    
    fetch(`${API_CONFIG.BASE_URL}/room_user_manager.php`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.status === 'success') {
            displayAvailableUsers(data.data.users);
        } else {
            throw new Error(data.message);
        }
    })
    .catch(error => {
        console.error('Error loading available users:', error);
        availableUsersTable.innerHTML = `
            <tr>
                <td colspan="5" class="text-center text-danger">
                    <i class="fas fa-exclamation-triangle"></i> 
                    Failed to load users: ${error.message}
                </td>
            </tr>
        `;
    });
}

// Function to display available users
function displayAvailableUsers(users) {
    const availableUsersTable = document.getElementById('availableUsersTable');
    
    if (!users || users.length === 0) {
        availableUsersTable.innerHTML = `
            <tr>
                <td colspan="5" class="text-center text-muted">
                    <i class="fas fa-users-slash"></i> No available users found.
                </td>
            </tr>
        `;
        return;
    }
    
    let html = '';
    users.forEach((user) => {
        const createdAt = new Date(user.created_at);
        const formattedDate = createdAt.toLocaleDateString();
        
        html += `
            <tr>
                <td><strong>${user.id}</strong></td>
                <td>${user.username}</td>
                <td>${user.name || '<span class="text-muted">N/A</span>'}</td>
                <td>${user.email}</td>
                <td>
                    <button class="btn btn-success btn-sm" onclick="addUserToRoom(${user.id})">
                        <i class="fas fa-user-plus me-1"></i> Add
                    </button>
                </td>
            </tr>
        `;
    });
    
    availableUsersTable.innerHTML = html;
}

// Function to add user to room
function addUserToRoom(userId) {
    const formData = new FormData();
    formData.append('action', 'add_member');
    formData.append('room_id', currentRoomId);
    formData.append('target_user_id', userId);
    formData.append('admin_id', 1);
    
    fetch(`${API_CONFIG.BASE_URL}/room_user_manager.php`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.status === 'success') {
            alert('User added to room successfully!');
            
            // Refresh the available users list
            loadAvailableUsers(currentRoomId);
            
            // Refresh room members list
            loadRoomMembers(currentRoomId);
            
           // Refresh main rooms list after 2 seconds
setTimeout(() => {
    if (typeof loadRooms === 'function') {
        loadRooms();
    } else {
        // Fallback: reload the page if function doesn't exist
        location.reload();
    }
}, 2000);
        } else {
            alert('Failed to add user: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error adding user to room:', error);
        alert('Failed to add user: ' + error.message);
    });
}

// Function to load room members
function loadRoomMembers(roomId) {
    const formData = new FormData();
    formData.append('action', 'get_room_members');
    formData.append('room_id', roomId);
    
    fetch(`${API_CONFIG.BASE_URL}/room_user_manager.php`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.status === 'success') {
            displayRoomMembers(data.data.all_members);
        } else {
            console.error('Failed to load room members:', data.message);
        }
    })
    .catch(error => {
        console.error('Error loading room members:', error);
    });
}

// Function to display room members
function displayRoomMembers(members) {
    const roomMembersTable = document.getElementById('roomMembersTable');
    
    if (!members || members.length === 0) {
        roomMembersTable.innerHTML = `
            <tr>
                <td colspan="7" class="text-center text-muted">
                    <i class="fas fa-users-slash"></i> No members in this room.
                </td>
            </tr>
        `;
        return;
    }
    
    let html = '';
    members.forEach((member) => {
        const joinedAt = new Date(member.joined_at);
        const formattedDate = joinedAt.toLocaleString();
        
        html += `
            <tr>
                <td>${member.user_id}</td>
                <td>${member.username}</td>
                <td>${member.name || '<span class="text-muted">N/A</span>'}</td>
                <td>${member.email}</td>
                <td>
                    <span class="badge ${member.is_host ? 'bg-success' : 'bg-secondary'}">
                        ${member.is_host ? 'Host' : 'Member'}
                    </span>
                </td>
                <td>
                    ${member.has_seat ? 
                        `<span class="badge bg-info">Seat ${member.seat_number}</span>` : 
                        `<span class="badge bg-warning">No Seat</span>`
                    }
                </td>
                <td>
                    ${!member.is_host ? `
                        <button class="btn btn-danger btn-sm" onclick="removeUserFromRoom(${member.user_id})">
                            <i class="fas fa-user-minus"></i>
                        </button>
                    ` : `
                        <span class="text-muted">Room Creator</span>
                    `}
                </td>
            </tr>
        `;
    });
    
    roomMembersTable.innerHTML = html;
}

// Function to remove user from room
function removeUserFromRoom(userId) {
    if (!confirm('Are you sure you want to remove this user from the room?')) {
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'remove_member');
    formData.append('room_id', currentRoomId);
    formData.append('target_user_id', userId);
    formData.append('admin_id', 1);
    
    fetch(`${API_CONFIG.BASE_URL}/room_user_manager.php`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.status === 'success') {
            alert('User removed from room successfully!');
            
            // Refresh members list
            loadRoomMembers(currentRoomId);
            
            // Refresh available users list (if add modal is open)
            if (document.getElementById('addMemberModal').classList.contains('show')) {
                loadAvailableUsers(currentRoomId);
            }
            
          // Refresh main rooms list after 2 seconds
setTimeout(() => {
    if (typeof loadRooms === 'function') {
        loadRooms();
    } else {
        // Fallback: reload the page if function doesn't exist
        location.reload();
    }
}, 2000);
        } else {
            alert('Failed to remove user: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error removing user from room:', error);
        alert('Failed to remove user: ' + error.message);
    });
}

// Function to search users for adding to room
function searchUsersForRoom() {
    const searchTerm = document.getElementById('userSearchInput').value.trim();
    
    if (!searchTerm) {
        alert('Please enter a search term');
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'search_users');
    formData.append('search_term', searchTerm);
    formData.append('room_id', currentRoomId);
    
    const searchResultsTable = document.getElementById('searchResultsTable');
    searchResultsTable.innerHTML = `
        <tr>
            <td colspan="6" class="text-center">
                <div class="spinner-border text-primary" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <p class="mt-2">Searching users...</p>
            </td>
        </tr>
    `;
    
    fetch(`${API_CONFIG.BASE_URL}/room_user_manager.php`, {
        method: 'POST',
        headers: {
            'Authorization': `Bearer ${API_CONFIG.AUTH_TOKEN}`
        },
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.status === 'success') {
            displaySearchResults(data.data.users);
        } else {
            throw new Error(data.message);
        }
    })
    .catch(error => {
        console.error('Error searching users:', error);
        searchResultsTable.innerHTML = `
            <tr>
                <td colspan="6" class="text-center text-danger">
                    <i class="fas fa-exclamation-triangle"></i> 
                    Search failed: ${error.message}
                </td>
            </tr>
        `;
    });
}

// Function to display search results
function displaySearchResults(users) {
    const searchResultsTable = document.getElementById('searchResultsTable');
    
    if (!users || users.length === 0) {
        searchResultsTable.innerHTML = `
            <tr>
                <td colspan="6" class="text-center text-muted">
                    <i class="fas fa-search"></i> No users found matching your search.
                </td>
            </tr>
        `;
        return;
    }
    
    let html = '';
    users.forEach((user) => {
        const createdAt = new Date(user.created_at);
        const formattedDate = createdAt.toLocaleDateString();
        
        html += `
            <tr>
                <td><strong>${user.id}</strong></td>
                <td>${user.username}</td>
                <td>${user.name || '<span class="text-muted">N/A</span>'}</td>
                <td>${user.email}</td>
                <td>${user.country || '<span class="text-muted">N/A</span>'}</td>
                <td>
                    <button class="btn btn-success btn-sm" onclick="addUserToRoom(${user.id})">
                        <i class="fas fa-user-plus me-1"></i> Add to Room
                    </button>
                </td>
            </tr>
        `;
    });
    
    searchResultsTable.innerHTML = html;
}


</script>

<style>
/* Prevent dark overlay / stuck modal backdrop */
body:not(.modal-open) .modal-backdrop {
    display: none !important;
}
.modal-backdrop.fade.show + .modal-backdrop.fade.show {
    display: none !important;
}

.table-responsive {
    border-radius: 0.375rem;
    
}

.table td {
    vertical-align: middle;
}

.room-dp-cell {
    display: inline-flex;
    min-width: 116px;
    flex-direction: column;
    align-items: center;
    gap: 0.4rem;
}

.room-dp-thumbnail,
.table td img.room-dp-thumbnail {
    display: block;
    inline-size: 56px !important;
    block-size: 56px !important;
    min-width: 56px;
    min-height: 56px;
    max-width: 56px;
    max-height: 56px;
    aspect-ratio: 1 / 1;
    flex: 0 0 56px;
    box-sizing: border-box;
    border: 2px solid #e2e8f0;
    border-radius: 50% !important;
    background: #f8f9fa;
    object-fit: cover !important;
    object-position: center;
}

.room-dp-actions .btn {
    min-height: 30px;
    padding: 0.25rem 0.5rem;
}

.room-action-icon {
    display: inline-block;
    width: 16px;
    height: 16px;
    fill: currentColor;
    vertical-align: -0.125em;
}

.room-dp-action-btn {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    white-space: nowrap;
}

.room-dp-hash {
    cursor: help;
    white-space: nowrap;
}

.badge {
    font-size: 0.75em;
}

.btn-group-sm .btn {
    padding: 0.25rem 0.5rem;
}

@media (max-width: 768px) {
    .table-responsive {
        font-size: 0.875rem;
    }
    
    .btn-group-sm .btn {
        padding: 0.2rem 0.4rem;
    }
}

.modal-header {
    border-bottom: none;
}

.modal-footer {
    border-top: none;
}

.nav-tabs .nav-link.active {
    border-bottom: 3px solid #0d6efd;
    font-weight: 500;
}

.card {
    border: none;
    box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
}

.card .card-body {
    padding: 1.25rem;
}
/* Enhanced delete modal styling */
#deleteConfirmModal .modal-header {
    background: linear-gradient(135deg, #dc3545, #c82333);
}

#confirmDeleteInput:valid {
    border-color: #198754;
    box-shadow: 0 0 0 0.2rem rgba(25, 135, 84, 0.25);
}

#confirmDeleteInput:invalid {
    border-color: #dc3545;
    box-shadow: 0 0 0 0.2rem rgba(220, 53, 69, 0.25);
}

.btn-danger:disabled {
    background-color: #6c757d;
    border-color: #6c757d;
    opacity: 0.65;
}
</style>

<?php
foot();
?>
