<?php
/**
 * AGENCY MANAGEMENT WEBSOCKET SERVER
 * Real-time agency management system with CRUD operations, member management
 * Port: 8043
 */

require_once 'vendor/autoload.php';
use Ratchet\MessageComponentInterface;
use Ratchet\ConnectionInterface;
use Ratchet\WebSocket\WsServer;
use Ratchet\Http\HttpServer;
use Ratchet\Server\IoServer;

class AgencyWebSocket implements MessageComponentInterface {
    protected $clients;
    protected $userConnections;
    protected $conn; // Database connection
    
    public function __construct() {
        $this->clients = new \SplObjectStorage;
        $this->userConnections = [];
        $this->initializeDatabase();
        
        echo "🏢 Agency Management WebSocket Server Started\n";
        echo "📡 Listening on port 8043\n";
    }

    /**
     * Initialize database connection
     */
    private function initializeDatabase() {
        try {
            include 'websocket_config.php';            
            $this->conn = $conn;
            echo "✅ Database connection established\n";
        } catch (Exception $e) {
            echo "❌ Database connection failed: " . $e->getMessage() . "\n";
        }
    }

    public function onOpen(ConnectionInterface $conn) {
        $this->clients->attach($conn);
        $connId = $this->getConnectionId($conn);
        
        try {
            $request = $conn->httpRequest;
            $queryString = $request->getUri()->getQuery();
            parse_str($queryString, $params);
            
            $userId = isset($params['user_id']) ? (int)$params['user_id'] : null;
            
            if ($userId) {
                $this->userConnections[$connId] = [
                    'user_id' => $userId,
                    'username' => $params['username'] ?? null,
                    'user_name' => $params['name'] ?? null,
                    'profile_url' => $params['profile_url'] ?? null,
                    'connection' => $conn
                ];
                
                echo "👤 User $userId connected to agency system (Connection: $connId)\n";
                
                // Send initial agency data
                $this->sendInitialAgencyData($conn, $userId);
            } else {
                echo "⚠️ Agency connection without user_id: {$connId}\n";
            }
        } catch (Exception $e) {
            echo "❌ Error extracting query params: {$e->getMessage()}\n";
        }
        
        echo "🔗 New agency connection: {$connId}\n";
    }

    public function onMessage(ConnectionInterface $from, $msg) {
        try {
            $data = json_decode($msg, true);
            
            if (!$data || !isset($data['action'])) {
                $this->sendError($from, 'Invalid message format');
                return;
            }

            $action = $data['action'];
            $userId = $data['user_id'] ?? null;

            echo "📨 Agency Action: $action, User: $userId\n";

            switch ($action) {
                case 'create_agency':
                    $this->handleCreateAgency($from, $data);
                    break;
                    
                case 'update_agency':
                    $this->handleUpdateAgency($from, $data);
                    break;
                    
                case 'delete_agency':
                    $this->handleDeleteAgency($from, $data);
                    break;
                    
                case 'get_agency':
                    $this->handleGetAgency($from, $data);
                    break;
                    
                case 'get_all_agencies':
                    $this->handleGetAllAgencies($from, $data);
                    break;
                    
                case 'add_member':
                    $this->handleAddMember($from, $data);
                    break;
                    
                case 'remove_member':
                    $this->handleRemoveMember($from, $data);
                    break;
                    
                case 'get_members':
                    $this->handleGetMembers($from, $data);
                    break;
                    
                case 'get_all_users':
                    $this->handleGetAllUsers($from, $data);
                    break;
                    
                case 'get_user':
                    $this->handleGetUser($from, $data);
                    break;
                    
                case 'get_stats':
                    $this->handleGetStats($from, $data);
                    break;
                    
                case 'join_agency':
                    $this->handleJoinAgency($from, $data);
                    break;
                    
                case 'leave_agency':
                    $this->handleLeaveAgency($from, $data);
                    break;
                    
                case 'search_agencies':
                    $this->handleSearchAgencies($from, $data);
                    break;
                    
                default:
                    echo "❌ Unknown agency action: $action\n";
                    $this->sendError($from, 'Unknown action: ' . $action);
            }
        } catch (Exception $e) {
            $this->sendError($from, 'Error: ' . $e->getMessage());
        }
    }

    public function onClose(ConnectionInterface $conn) {
        $connId = $this->getConnectionId($conn);
        
        if (isset($this->userConnections[$connId])) {
            $userInfo = $this->userConnections[$connId];
            echo "👋 User {$userInfo['user_id']} disconnected from agency system (Connection: $connId)\n";
            unset($this->userConnections[$connId]);
        }
        
        $this->clients->detach($conn);
        echo "❌ Agency connection closed: {$connId}\n";
    }

    public function onError(ConnectionInterface $conn, \Exception $e) {
        $connId = $this->getConnectionId($conn);
        echo "❌ Agency error for connection {$connId}: {$e->getMessage()}\n";
        $conn->close();
    }

    /**
     * Generate unique 8-digit agency code
     */
    private function generateUniqueAgencyCode() {
        do {
            $code = str_pad(rand(0, 99999999), 8, '0', STR_PAD_LEFT);
            $check = $this->conn->prepare("SELECT id FROM agencies WHERE agency_code = ?");
            $check->bind_param("s", $code);
            $check->execute();
            $result = $check->get_result();
        } while ($result->num_rows > 0);
        return $code;
    }

    /**
     * Check if user is agency owner
     */
    private function isAgencyOwner($agency_id, $user_id) {
        $check = $this->conn->prepare("SELECT id FROM agencies WHERE id = ? AND user_id = ?");
        $check->bind_param("ii", $agency_id, $user_id);
        $check->execute();
        $result = $check->get_result();
        return $result->num_rows > 0;
    }

    /**
     * Handle create agency
     */
    private function handleCreateAgency(ConnectionInterface $conn, $data) {
        $userId = $data['user_id'] ?? null;
        $agencyName = $data['agency_name'] ?? '';
        
        if (empty($userId) || empty($agencyName)) {
            $this->sendError($conn, 'user_id and agency_name are required');
            return;
        }

        try {
            // Check if user exists
            $check_user_exists = $this->conn->prepare("SELECT id, username, email FROM users WHERE id = ?");
            $check_user_exists->bind_param("i", $userId);
            $check_user_exists->execute();
            $user_result = $check_user_exists->get_result();
            
            if ($user_result->num_rows === 0) {
                $this->sendError($conn, 'User not found');
                return;
            }

            // Check if user already has an agency
            $check_user = $this->conn->prepare("SELECT id FROM agencies WHERE user_id = ?");
            $check_user->bind_param("i", $userId);
            $check_user->execute();
            
            if ($check_user->get_result()->num_rows > 0) {
                $this->sendError($conn, 'User already has an agency');
                return;
            }

            $createdBy = (int) ($data['created_by'] ?? $data['created_by_admin_id'] ?? $data['actor_user_id'] ?? $data['admin_id'] ?? 0);
            $createdByRole = strtolower(trim((string) ($data['created_by_role'] ?? $data['actor_role'] ?? $data['staff_role'] ?? '')));
            if ($createdBy > 0 && $createdBy !== (int) $userId) {
                $helper = __DIR__ . '/agency_approval_helper.php';
                if (is_file($helper)) {
                    require_once $helper;
                }
                if (function_exists('agency_queue_owner_approval')) {
                    $queued = agency_queue_owner_approval($this->conn, [
                        'user_id' => (int) $userId,
                        'agency_name' => $agencyName,
                        'country' => $data['country'] ?? 'Global',
                        'created_by' => $createdBy,
                        'created_by_role' => $createdByRole,
                    ]);
                    if (!empty($queued['ok'])) {
                        $this->sendSuccess($conn, $queued['message'], $queued['data']);
                    } else {
                        $this->sendError($conn, $queued['message'] ?? 'Failed to queue agency approval');
                    }
                    return;
                }
            }

            // Generate unique agency code
            $agencyCode = $this->generateUniqueAgencyCode();

            // Insert new agency
            $insert_stmt = $this->conn->prepare("
                INSERT INTO agencies (user_id, agency_name, agency_code, created_at) 
                VALUES (?, ?, ?, NOW())
            ");
            $insert_stmt->bind_param("iss", $userId, $agencyName, $agencyCode);
            
            if ($insert_stmt->execute()) {
                $newAgencyId = $insert_stmt->insert_id;
                
                // Get created agency details
                $get_agency = $this->conn->prepare("
                    SELECT a.*, u.username as owner_username, u.email as owner_email 
                    FROM agencies a 
                    JOIN users u ON a.user_id = u.id 
                    WHERE a.id = ?
                ");
                $get_agency->bind_param("i", $newAgencyId);
                $get_agency->execute();
                $agency_data = $get_agency->get_result()->fetch_assoc();
                
                $this->sendSuccess($conn, 'Agency created successfully', [
                    "agency" => $agency_data
                ]);
                
                echo "✅ Agency created: $agencyName (ID: $newAgencyId) by user $userId\n";
                
                // Private: only the owner should see agency_created
                $this->broadcastAgencyUpdate('agency_created', $agency_data, (int) $userId);
                
            } else {
                $this->sendError($conn, 'Failed to create agency');
            }
        } catch (Exception $e) {
            $this->sendError($conn, 'Create agency failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle update agency
     */
    private function handleUpdateAgency(ConnectionInterface $conn, $data) {
        $agencyId = $data['agency_id'] ?? null;
        $agencyName = $data['agency_name'] ?? '';
        $userId = $data['user_id'] ?? null;
        
        if (empty($agencyId) || empty($agencyName) || empty($userId)) {
            $this->sendError($conn, 'agency_id, agency_name, and user_id are required');
            return;
        }

        try {
            // Verify user owns the agency
            if (!$this->isAgencyOwner($agencyId, $userId)) {
                $this->sendError($conn, 'Only agency owner can update agency details');
                return;
            }

            $update_stmt = $this->conn->prepare("
                UPDATE agencies SET agency_name = ?, updated_at = NOW() WHERE id = ?
            ");
            $update_stmt->bind_param("si", $agencyName, $agencyId);
            
            if ($update_stmt->execute()) {
                // Get updated agency details
                $get_agency = $this->conn->prepare("
                    SELECT a.*, u.username as owner_username, u.email as owner_email 
                    FROM agencies a 
                    JOIN users u ON a.user_id = u.id 
                    WHERE a.id = ?
                ");
                $get_agency->bind_param("i", $agencyId);
                $get_agency->execute();
                $agency_data = $get_agency->get_result()->fetch_assoc();
                
                $this->sendSuccess($conn, 'Agency updated successfully', [
                    "agency" => $agency_data
                ]);
                
                echo "✅ Agency updated: $agencyName (ID: $agencyId) by user $userId\n";
                
                // Broadcast agency update
                $this->broadcastAgencyUpdate('agency_updated', $agency_data);
                
            } else {
                $this->sendError($conn, 'Failed to update agency');
            }
        } catch (Exception $e) {
            $this->sendError($conn, 'Update agency failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle delete agency
     */
    private function handleDeleteAgency(ConnectionInterface $conn, $data) {
        $agencyId = $data['agency_id'] ?? null;
        $userId = $data['user_id'] ?? null;
        
        if (empty($agencyId) || empty($userId)) {
            $this->sendError($conn, 'agency_id and user_id are required');
            return;
        }

        try {
            // Verify user owns the agency
            if (!$this->isAgencyOwner($agencyId, $userId)) {
                $this->sendError($conn, 'Only agency owner can delete agency');
                return;
            }

            // Start transaction
            $this->conn->begin_transaction();

            try {
                // Get agency info before deletion for broadcasting
                $get_agency = $this->conn->prepare("SELECT * FROM agencies WHERE id = ?");
                $get_agency->bind_param("i", $agencyId);
                $get_agency->execute();
                $agency_data = $get_agency->get_result()->fetch_assoc();

                // Remove all agency members first
                $remove_members = $this->conn->prepare("DELETE FROM agency_members WHERE agency_id = ?");
                $remove_members->bind_param("i", $agencyId);
                $remove_members->execute();

                // Delete agency
                $delete_stmt = $this->conn->prepare("DELETE FROM agencies WHERE id = ?");
                $delete_stmt->bind_param("i", $agencyId);
                
                if ($delete_stmt->execute()) {
                    $this->conn->commit();
                    
                    $this->sendSuccess($conn, 'Agency deleted successfully');
                    
                    echo "✅ Agency deleted: ID $agencyId by user $userId\n";
                    
                    // Broadcast agency deletion
                    $this->broadcastAgencyUpdate('agency_deleted', $agency_data);
                    
                } else {
                    $this->conn->rollback();
                    $this->sendError($conn, 'Failed to delete agency');
                }
            } catch (Exception $e) {
                $this->conn->rollback();
                throw $e;
            }
        } catch (Exception $e) {
            $this->sendError($conn, 'Delete agency failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle get agency
     */
    private function handleGetAgency(ConnectionInterface $conn, $data) {
        $agencyId = $data['agency_id'] ?? null;
        
        if (empty($agencyId)) {
            $this->sendError($conn, 'agency_id is required');
            return;
        }

        try {
            $get_stmt = $this->conn->prepare("
                SELECT a.*, u.username as owner_username, u.email as owner_email 
                FROM agencies a 
                JOIN users u ON a.user_id = u.id 
                WHERE a.id = ?
            ");
            $get_stmt->bind_param("i", $agencyId);
            $get_stmt->execute();
            $result = $get_stmt->get_result();
            
            if ($result->num_rows > 0) {
                $agency_data = $result->fetch_assoc();
                
                // Get member count
                $member_count_stmt = $this->conn->prepare("
                    SELECT COUNT(*) as member_count FROM agency_members WHERE agency_id = ?
                ");
                $member_count_stmt->bind_param("i", $agencyId);
                $member_count_stmt->execute();
                $member_count = $member_count_stmt->get_result()->fetch_assoc()['member_count'];
                
                $agency_data['member_count'] = $member_count;
                
                $this->sendSuccess($conn, 'Agency retrieved successfully', [
                    "agency" => $agency_data
                ]);
            } else {
                $this->sendError($conn, 'Agency not found');
            }
        } catch (Exception $e) {
            $this->sendError($conn, 'Get agency failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle get all agencies
     */
    private function handleGetAllAgencies(ConnectionInterface $conn, $data) {
        $limit = $data['limit'] ?? 50;
        $offset = $data['offset'] ?? 0;
        $viewerCountry = null;

        if (!empty($data['filter_for_host']) || !empty($data['host_user_id']) || !empty($data['for_user_id']) || !empty($data['user_id']) || !empty($data['country']) || !empty($data['location'])) {
            require_once __DIR__ . '/agency_country_helper.php';
            agency_country_ensure_schema($this->conn);
            $viewerCountry = country_visibility_resolve_filter($this->conn, [
                'country' => $data['country'] ?? $data['location'] ?? '',
                'user_id' => $data['host_user_id'] ?? $data['for_user_id'] ?? $data['user_id'] ?? '',
            ]);
        }

        try {
            $where = '1=1';
            $types = '';
            $params = [];
            if ($viewerCountry !== null) {
                $where = country_visibility_build_where('a.country', $viewerCountry, $types, $params);
            }

            $sql = "
                SELECT 
                    a.*, 
                    u.username as owner_username,
                    u.email as owner_email,
                    (SELECT COUNT(*) FROM agency_members am WHERE am.agency_id = a.id) as member_count
                FROM agencies a 
                JOIN users u ON a.user_id = u.id 
                WHERE $where
                ORDER BY a.created_at DESC 
                LIMIT ? OFFSET ?
            ";
            $types .= 'ii';
            $params[] = (int) $limit;
            $params[] = (int) $offset;

            $get_all_stmt = $this->conn->prepare($sql);
            $get_all_stmt->bind_param($types, ...$params);
            $get_all_stmt->execute();
            $result = $get_all_stmt->get_result();
            
            $agencies = [];
            while ($row = $result->fetch_assoc()) {
                $agencies[] = agency_country_format_row($row);
            }
            $get_all_stmt->close();
            
            $countSql = "SELECT COUNT(*) as total FROM agencies a WHERE $where";
            $countTypes = substr($types, 0, -2);
            $countParams = array_slice($params, 0, -2);
            if ($countTypes !== '') {
                $count_stmt = $this->conn->prepare($countSql);
                $count_stmt->bind_param($countTypes, ...$countParams);
                $count_stmt->execute();
                $total_count = (int) $count_stmt->get_result()->fetch_assoc()['total'];
                $count_stmt->close();
            } else {
                $count_stmt = $this->conn->prepare("SELECT COUNT(*) as total FROM agencies");
                $count_stmt->execute();
                $total_count = (int) $count_stmt->get_result()->fetch_assoc()['total'];
                $count_stmt->close();
            }
            
            $this->sendSuccess($conn, 'Agencies retrieved successfully', [
                "total_agencies" => $total_count,
                "agencies" => $agencies,
                "filter" => ["country" => $viewerCountry],
            ]);
        } catch (Exception $e) {
            $this->sendError($conn, 'Get all agencies failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle add member
     */
    private function handleAddMember(ConnectionInterface $conn, $data) {
        $agencyId = $data['agency_id'] ?? null;
        $memberUserId = $data['member_user_id'] ?? null;
        $userId = $data['user_id'] ?? null;
        
        if (empty($agencyId) || empty($memberUserId) || empty($userId)) {
            $this->sendError($conn, 'agency_id, member_user_id, and user_id are required');
            return;
        }

        try {
            // Verify user owns the agency
            if (!$this->isAgencyOwner($agencyId, $userId)) {
                $this->sendError($conn, 'Only agency owner can add members');
                return;
            }

            // Check if member exists
            $check_member = $this->conn->prepare("SELECT id, username, email FROM users WHERE id = ?");
            $check_member->bind_param("i", $memberUserId);
            $check_member->execute();
            $member_result = $check_member->get_result();
            
            if ($member_result->num_rows === 0) {
                $this->sendError($conn, 'Member user not found');
                return;
            }

            // Check if member is already in agency
            $check_existing = $this->conn->prepare("SELECT id FROM agency_members WHERE agency_id = ? AND user_id = ?");
            $check_existing->bind_param("ii", $agencyId, $memberUserId);
            $check_existing->execute();
            
            if ($check_existing->get_result()->num_rows > 0) {
                $this->sendError($conn, 'User is already a member of this agency');
                return;
            }

            // Add member
            $add_member_stmt = $this->conn->prepare("
                INSERT INTO agency_members (agency_id, user_id, joined_at) 
                VALUES (?, ?, NOW())
            ");
            $add_member_stmt->bind_param("ii", $agencyId, $memberUserId);
            
            if ($add_member_stmt->execute()) {
                if (!function_exists('user_tag_assign') && is_file(__DIR__ . '/user_tag_helper.php')) {
                    require_once __DIR__ . '/user_tag_helper.php';
                }
                if (function_exists('user_tag_assign')) {
                    user_tag_assign($this->conn, (int) $memberUserId, 'Host');
                }
                $member_data = $member_result->fetch_assoc();
                
                $this->sendSuccess($conn, 'Member added successfully', [
                    "member" => $member_data
                ]);
                
                echo "✅ Member $memberUserId added to agency $agencyId by user $userId\n";
                
                // Notify the new member if online
                $this->notifyMemberAdded($memberUserId, $agencyId);
                
            } else {
                $this->sendError($conn, 'Failed to add member');
            }
        } catch (Exception $e) {
            $this->sendError($conn, 'Add member failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle remove member
     */
    private function handleRemoveMember(ConnectionInterface $conn, $data) {
        $agencyId = $data['agency_id'] ?? null;
        $memberUserId = $data['member_user_id'] ?? null;
        $userId = $data['user_id'] ?? null;
        
        if (empty($agencyId) || empty($memberUserId) || empty($userId)) {
            $this->sendError($conn, 'agency_id, member_user_id, and user_id are required');
            return;
        }

        try {
            // Verify user owns the agency
            if (!$this->isAgencyOwner($agencyId, $userId)) {
                $this->sendError($conn, 'Only agency owner can remove members');
                return;
            }

            $remove_member_stmt = $this->conn->prepare("
                DELETE FROM agency_members WHERE agency_id = ? AND user_id = ?
            ");
            $remove_member_stmt->bind_param("ii", $agencyId, $memberUserId);
            
            if ($remove_member_stmt->execute()) {
                $this->sendSuccess($conn, 'Member removed successfully');
                
                echo "✅ Member $memberUserId removed from agency $agencyId by user $userId\n";
                
                // Notify the removed member if online
                $this->notifyMemberRemoved($memberUserId, $agencyId);
                
            } else {
                $this->sendError($conn, 'Failed to remove member');
            }
        } catch (Exception $e) {
            $this->sendError($conn, 'Remove member failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle get members
     */
    private function handleGetMembers(ConnectionInterface $conn, $data) {
        $agencyId = $data['agency_id'] ?? null;
        
        if (empty($agencyId)) {
            $this->sendError($conn, 'agency_id is required');
            return;
        }

        try {
            $get_members_stmt = $this->conn->prepare("
                SELECT 
                    u.id, u.username, u.email, u.country, u.gender, u.created_at as user_created,
                    am.joined_at
                FROM agency_members am 
                JOIN users u ON am.user_id = u.id 
                WHERE am.agency_id = ? 
                ORDER BY am.joined_at DESC
            ");
            $get_members_stmt->bind_param("i", $agencyId);
            $get_members_stmt->execute();
            $result = $get_members_stmt->get_result();
            
            $members = [];
            while ($row = $result->fetch_assoc()) {
                $members[] = $row;
            }
            
            $this->sendSuccess($conn, 'Agency members retrieved successfully', [
                "agency_id" => $agencyId,
                "total_members" => count($members),
                "members" => $members
            ]);
        } catch (Exception $e) {
            $this->sendError($conn, 'Get members failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle get all users
     */
    private function handleGetAllUsers(ConnectionInterface $conn, $data) {
        $limit = $data['limit'] ?? 100;
        $offset = $data['offset'] ?? 0;
        
        try {
            $get_users_stmt = $this->conn->prepare("
                SELECT id, username, email, country, gender, created_at 
                FROM users 
                ORDER BY created_at DESC 
                LIMIT ? OFFSET ?
            ");
            $get_users_stmt->bind_param("ii", $limit, $offset);
            $get_users_stmt->execute();
            $result = $get_users_stmt->get_result();
            
            $users = [];
            while ($row = $result->fetch_assoc()) {
                $users[] = $row;
            }
            
            // Get total count
            $count_stmt = $this->conn->prepare("SELECT COUNT(*) as total FROM users");
            $count_stmt->execute();
            $total_count = $count_stmt->get_result()->fetch_assoc()['total'];
            
            $this->sendSuccess($conn, 'Users retrieved successfully', [
                "total_users" => $total_count,
                "users" => $users
            ]);
        } catch (Exception $e) {
            $this->sendError($conn, 'Get all users failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle get user
     */
    private function handleGetUser(ConnectionInterface $conn, $data) {
        $userId = $data['user_id'] ?? null;
        
        if (empty($userId)) {
            $this->sendError($conn, 'user_id is required');
            return;
        }

        try {
            $get_user_stmt = $this->conn->prepare("
                SELECT id, username, email, country, gender, created_at, profile_url
                FROM users 
                WHERE id = ?
            ");
            $get_user_stmt->bind_param("i", $userId);
            $get_user_stmt->execute();
            $result = $get_user_stmt->get_result();
            
            if ($result->num_rows > 0) {
                $user_data = $result->fetch_assoc();
                
                $this->sendSuccess($conn, 'User retrieved successfully', [
                    "user" => $user_data
                ]);
            } else {
                $this->sendError($conn, 'User not found');
            }
        } catch (Exception $e) {
            $this->sendError($conn, 'Get user failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle get stats
     */
    private function handleGetStats(ConnectionInterface $conn, $data) {
        try {
            // Total agencies
            $agencies_stmt = $this->conn->prepare("SELECT COUNT(*) as total FROM agencies");
            $agencies_stmt->execute();
            $total_agencies = $agencies_stmt->get_result()->fetch_assoc()['total'];
            
            // Total members
            $members_stmt = $this->conn->prepare("SELECT COUNT(*) as total FROM agency_members");
            $members_stmt->execute();
            $total_members = $members_stmt->get_result()->fetch_assoc()['total'];
            
            // Total users
            $users_stmt = $this->conn->prepare("SELECT COUNT(*) as total FROM users");
            $users_stmt->execute();
            $total_users = $users_stmt->get_result()->fetch_assoc()['total'];
            
            // Agencies created today
            $today_stmt = $this->conn->prepare("
                SELECT COUNT(*) as total FROM agencies WHERE DATE(created_at) = CURDATE()
            ");
            $today_stmt->execute();
            $agencies_today = $today_stmt->get_result()->fetch_assoc()['total'];
            
            $this->sendSuccess($conn, 'Statistics retrieved successfully', [
                "total_agencies" => $total_agencies,
                "total_members" => $total_members,
                "total_users" => $total_users,
                "agencies_created_today" => $agencies_today
            ]);
        } catch (Exception $e) {
            $this->sendError($conn, 'Get stats failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle join agency (user requests to join)
     */
    private function handleJoinAgency(ConnectionInterface $conn, $data) {
        $agencyId = $data['agency_id'] ?? null;
        $userId = $data['user_id'] ?? null;
        
        if (empty($agencyId) || empty($userId)) {
            $this->sendError($conn, 'agency_id and user_id are required');
            return;
        }

        try {
            // Check if agency exists
            $check_agency = $this->conn->prepare("SELECT id, agency_name, user_id as owner_id FROM agencies WHERE id = ?");
            $check_agency->bind_param("i", $agencyId);
            $check_agency->execute();
            $agency_result = $check_agency->get_result();
            
            if ($agency_result->num_rows === 0) {
                $this->sendError($conn, 'Agency not found');
                return;
            }

            $agency = $agency_result->fetch_assoc();

            // Check if user is already in agency
            $check_existing = $this->conn->prepare("SELECT id FROM agency_members WHERE agency_id = ? AND user_id = ?");
            $check_existing->bind_param("ii", $agencyId, $userId);
            $check_existing->execute();
            
            if ($check_existing->get_result()->num_rows > 0) {
                $this->sendError($conn, 'You are already a member of this agency');
                return;
            }

            // For now, auto-join. In future, this could require approval
            $join_stmt = $this->conn->prepare("
                INSERT INTO agency_members (agency_id, user_id, joined_at) 
                VALUES (?, ?, NOW())
            ");
            $join_stmt->bind_param("ii", $agencyId, $userId);
            
            if ($join_stmt->execute()) {
                if (!function_exists('user_tag_assign') && is_file(__DIR__ . '/user_tag_helper.php')) {
                    require_once __DIR__ . '/user_tag_helper.php';
                }
                if (function_exists('user_tag_assign')) {
                    user_tag_assign($this->conn, (int) $userId, 'Host');
                }
                $this->sendSuccess($conn, 'Successfully joined agency', [
                    "agency_id" => $agencyId,
                    "agency_name" => $agency['agency_name']
                ]);
                
                echo "✅ User $userId joined agency $agencyId\n";
                
                // Notify agency owner
                $this->notifyAgencyOwner($agency['owner_id'], $userId, $agencyId, 'member_joined');
                
            } else {
                $this->sendError($conn, 'Failed to join agency');
            }
        } catch (Exception $e) {
            $this->sendError($conn, 'Join agency failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle leave agency
     */
    private function handleLeaveAgency(ConnectionInterface $conn, $data) {
        $agencyId = $data['agency_id'] ?? null;
        $userId = $data['user_id'] ?? null;
        
        if (empty($agencyId) || empty($userId)) {
            $this->sendError($conn, 'agency_id and user_id are required');
            return;
        }

        try {
            $leave_stmt = $this->conn->prepare("
                DELETE FROM agency_members WHERE agency_id = ? AND user_id = ?
            ");
            $leave_stmt->bind_param("ii", $agencyId, $userId);
            
            if ($leave_stmt->execute()) {
                $this->sendSuccess($conn, 'Successfully left agency');
                
                echo "✅ User $userId left agency $agencyId\n";
                
            } else {
                $this->sendError($conn, 'Failed to leave agency');
            }
        } catch (Exception $e) {
            $this->sendError($conn, 'Leave agency failed: ' . $e->getMessage());
        }
    }

    /**
     * Handle search agencies
     */
    private function handleSearchAgencies(ConnectionInterface $conn, $data) {
        $searchTerm = $data['search_term'] ?? '';
        $limit = $data['limit'] ?? 20;
        $offset = $data['offset'] ?? 0;
        
        if (empty($searchTerm)) {
            $this->sendError($conn, 'search_term is required');
            return;
        }

        try {
            $searchTerm = "%$searchTerm%";
            
            $search_stmt = $this->conn->prepare("
                SELECT 
                    a.*, 
                    u.username as owner_username,
                    (SELECT COUNT(*) FROM agency_members am WHERE am.agency_id = a.id) as member_count
                FROM agencies a 
                JOIN users u ON a.user_id = u.id 
                WHERE a.agency_name LIKE ? OR a.agency_code LIKE ?
                ORDER BY a.created_at DESC 
                LIMIT ? OFFSET ?
            ");
            $search_stmt->bind_param("ssii", $searchTerm, $searchTerm, $limit, $offset);
            $search_stmt->execute();
            $result = $search_stmt->get_result();
            
            $agencies = [];
            while ($row = $result->fetch_assoc()) {
                $agencies[] = $row;
            }
            
            $this->sendSuccess($conn, 'Agency search completed', [
                "search_term" => $searchTerm,
                "results" => $agencies,
                "total_results" => count($agencies)
            ]);
        } catch (Exception $e) {
            $this->sendError($conn, 'Search agencies failed: ' . $e->getMessage());
        }
    }

    /**
     * Send initial agency data when connection opens
     */
    private function sendInitialAgencyData(ConnectionInterface $conn, $userId) {
        try {
            // Get user's agency if any
            $user_agency_stmt = $this->conn->prepare("
                SELECT a.* FROM agencies a WHERE a.user_id = ?
            ");
            $user_agency_stmt->bind_param("i", $userId);
            $user_agency_stmt->execute();
            $user_agency = $user_agency_stmt->get_result()->fetch_assoc();
            
            // Get agencies user is member of
            $member_agencies_stmt = $this->conn->prepare("
                SELECT a.* FROM agencies a 
                JOIN agency_members am ON a.id = am.agency_id 
                WHERE am.user_id = ?
            ");
            $member_agencies_stmt->bind_param("i", $userId);
            $member_agencies_stmt->execute();
            $member_agencies_result = $member_agencies_stmt->get_result();
            
            $member_agencies = [];
            while ($agency = $member_agencies_result->fetch_assoc()) {
                $member_agencies[] = $agency;
            }

            $initial_data = [
                "event" => "agency:initial_data",
                "data" => [
                    "user_agency" => $user_agency,
                    "member_agencies" => $member_agencies,
                    "total_member_agencies" => count($member_agencies)
                ]
            ];
            
            $conn->send(json_encode($initial_data));
            echo "✅ Sent initial agency data to user $userId\n";
            
        } catch (Exception $e) {
            echo "❌ Error sending initial agency data: " . $e->getMessage() . "\n";
        }
    }

    /**
     * Broadcast agency updates.
     * agency_created is owner-only; other events can stay list-wide.
     */
    private function broadcastAgencyUpdate($event, $data, $onlyUserId = 0) {
        $message = json_encode([
            "event" => "agency:update",
            "data" => [
                "type" => $event,
                "agency" => $data,
                "timestamp" => date("Y-m-d H:i:s")
            ]
        ]);

        $onlyUserId = (int) $onlyUserId;
        foreach ($this->clients as $client) {
            if ($onlyUserId > 0) {
                $connId = method_exists($this, 'getConnectionId') ? $this->getConnectionId($client) : spl_object_id($client);
                $uid = (int) ($this->userConnections[$connId]['user_id'] ?? 0);
                if ($uid !== $onlyUserId) {
                    continue;
                }
            }
            $client->send($message);
        }
        
        echo "📢 Broadcasted agency update: $event" . ($onlyUserId > 0 ? " (user $onlyUserId only)" : "") . "\n";
    }

    /**
     * Notify member when added to agency
     */
    private function notifyMemberAdded($memberUserId, $agencyId) {
        foreach ($this->userConnections as $userInfo) {
            if ($userInfo['user_id'] == $memberUserId) {
                try {
                    // Get agency info
                    $agency_stmt = $this->conn->prepare("SELECT agency_name FROM agencies WHERE id = ?");
                    $agency_stmt->bind_param("i", $agencyId);
                    $agency_stmt->execute();
                    $agency = $agency_stmt->get_result()->fetch_assoc();
                    
                    $notification = [
                        "event" => "agency:member_added",
                        "data" => [
                            "agency_id" => $agencyId,
                            "agency_name" => $agency['agency_name'],
                            "timestamp" => date("Y-m-d H:i:s")
                        ]
                    ];
                    
                    $userInfo['connection']->send(json_encode($notification));
                    echo "📢 Notified user $memberUserId about agency membership\n";
                    
                } catch (Exception $e) {
                    echo "❌ Error notifying member: " . $e->getMessage() . "\n";
                }
                break;
            }
        }
    }

    /**
     * Notify member when removed from agency
     */
    private function notifyMemberRemoved($memberUserId, $agencyId) {
        foreach ($this->userConnections as $userInfo) {
            if ($userInfo['user_id'] == $memberUserId) {
                try {
                    $notification = [
                        "event" => "agency:member_removed",
                        "data" => [
                            "agency_id" => $agencyId,
                            "timestamp" => date("Y-m-d H:i:s")
                        ]
                    ];
                    
                    $userInfo['connection']->send(json_encode($notification));
                    echo "📢 Notified user $memberUserId about agency removal\n";
                    
                } catch (Exception $e) {
                    echo "❌ Error notifying member: " . $e->getMessage() . "\n";
                }
                break;
            }
        }
    }

    /**
     * Notify agency owner about member activity
     */
    private function notifyAgencyOwner($ownerId, $memberId, $agencyId, $action) {
        foreach ($this->userConnections as $userInfo) {
            if ($userInfo['user_id'] == $ownerId) {
                try {
                    // Get member info
                    $member_stmt = $this->conn->prepare("SELECT username FROM users WHERE id = ?");
                    $member_stmt->bind_param("i", $memberId);
                    $member_stmt->execute();
                    $member = $member_stmt->get_result()->fetch_assoc();
                    
                    $notification = [
                        "event" => "agency:owner_notification",
                        "data" => [
                            "action" => $action,
                            "member_id" => $memberId,
                            "member_username" => $member['username'],
                            "agency_id" => $agencyId,
                            "timestamp" => date("Y-m-d H:i:s")
                        ]
                    ];
                    
                    $userInfo['connection']->send(json_encode($notification));
                    echo "📢 Notified agency owner $ownerId about $action\n";
                    
                } catch (Exception $e) {
                    echo "❌ Error notifying agency owner: " . $e->getMessage() . "\n";
                }
                break;
            }
        }
    }

    /**
     * Get unique connection ID
     */
    private function getConnectionId(ConnectionInterface $conn) {
        return spl_object_hash($conn);
    }

    /**
     * Send success response
     */
    private function sendSuccess(ConnectionInterface $conn, $message, $data = []) {
        $response = [
            'status' => 'success',
            'message' => $message,
            'data' => $data
        ];
        $conn->send(json_encode($response));
    }

    /**
     * Send error response
     */
    private function sendError(ConnectionInterface $conn, $message) {
        $response = [
            'status' => 'error',
            'message' => $message
        ];
        $conn->send(json_encode($response));
    }
}

// 🚀 Start WebSocket Server
echo "🚀 Starting Agency Management WebSocket Server...\n";

$port = (int) (getenv('AGENCY_WS_PORT') ?: 8043);

$server = IoServer::factory(
    new HttpServer(
        new WsServer(
            new AgencyWebSocket()
        )
    ),
    $port
);

echo "✅ Agency Management WebSocket Server running on port $port\n";
echo "📡 Use ws://localhost:$port for connections\n";
echo "💡 Make sure to allow port $port in your firewall\n";

$server->run();
?>

