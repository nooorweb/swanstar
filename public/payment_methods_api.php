<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

require_once 'config.php';
require_once __DIR__ . '/api_cache_helper.php';

function payment_methods_ensure_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $pm = [];
    $res = @$conn->query('SHOW COLUMNS FROM payment_methods');
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $pm[strtolower((string) $row['Field'])] = true;
        }
    }
    if (!isset($pm['country'])) {
        @$conn->query("ALTER TABLE payment_methods ADD COLUMN country VARCHAR(100) NULL DEFAULT NULL AFTER name");
    }
    $bk = [];
    $bres = @$conn->query('SHOW COLUMNS FROM banks');
    if ($bres) {
        while ($row = $bres->fetch_assoc()) {
            $bk[strtolower((string) $row['Field'])] = true;
        }
    }
    if ($bk && empty($bk['is_active'])) {
        @$conn->query('ALTER TABLE banks ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1');
    }
}

function payment_methods_sync_bank(mysqli $conn, string $name, string $country, ?string $logo, int $isActive): void
{
    $name = trim($name);
    if ($name === '') {
        return;
    }
    $country = trim($country);
    if (strcasecmp($country, 'Global') === 0 || strcasecmp($country, 'All') === 0) {
        $country = '';
    }
    $logo = (string) $logo;
    $stmt = $conn->prepare(
        'SELECT id FROM banks WHERE LOWER(name) = LOWER(?) AND LOWER(COALESCE(country, \'\')) = LOWER(?) LIMIT 1'
    );
    if (!$stmt) {
        return;
    }
    $stmt->bind_param('ss', $name, $country);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row) {
        $id = (int) $row['id'];
        $upd = $conn->prepare('UPDATE banks SET name = ?, country = ?, logo = ?, is_active = ? WHERE id = ?');
        if ($upd) {
            $upd->bind_param('sssii', $name, $country, $logo, $isActive, $id);
            $upd->execute();
            $upd->close();
        }
        return;
    }
    $ins = $conn->prepare('INSERT INTO banks (name, logo, country, is_active) VALUES (?, ?, ?, ?)');
    if ($ins) {
        $ins->bind_param('sssi', $name, $logo, $country, $isActive);
        $ins->execute();
        $ins->close();
    }
}

function payment_methods_cache_bust(): void
{
    if (function_exists('api_cache_bust_prefix')) {
        api_cache_bust_prefix('payment_methods');
    }
}

class PaymentMethodsAPI {
    private $conn;
    
    public function __construct($conn) {
        $this->conn = $conn;
        payment_methods_ensure_schema($conn);
    }
    
    // Get all payment methods
    public function getPaymentMethods() {
        $methods = [];
        $seen = [];

        $banks = @$this->conn->query("SELECT id, name, country, logo, COALESCE(is_active, 1) AS is_active FROM banks ORDER BY country ASC, name ASC");
        if ($banks) {
            while ($row = $banks->fetch_assoc()) {
                $name = (string) ($row['name'] ?? '');
                $country = (string) ($row['country'] ?? '');
                $key = strtolower($name . '|' . $country);
                $seen[$key] = true;
                $methods[] = [
                    'id' => (int) $row['id'],
                    'bank_id' => (int) $row['id'],
                    'source' => 'bank',
                    'name' => $name,
                    'country' => $country,
                    'account_number' => '',
                    'phone_number' => '',
                    'description' => '',
                    'image_path' => (string) ($row['logo'] ?? ''),
                    'type' => 'mobile_wallet',
                    'is_active' => (int) ($row['is_active'] ?? 1),
                ];
            }
        }

        $stmt = $this->conn->prepare("
            SELECT id, name, country, account_number, phone_number, description, image_path, type, is_active, created_at 
            FROM payment_methods 
            ORDER BY is_active DESC, country ASC, created_at DESC
        ");
        if ($stmt) {
            $stmt->execute();
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $key = strtolower(trim((string) ($row['name'] ?? '')) . '|' . trim((string) ($row['country'] ?? '')));
                if (isset($seen[$key])) {
                    continue;
                }
                $row['source'] = 'payment_method';
                $row['bank_id'] = null;
                $methods[] = $row;
            }
        }
        return $methods;
    }
    
    // Upload image
    public function uploadImage($file) {
        // Use absolute path for upload directory
        $upload_dir = __DIR__ . '/uploads/payment_methods/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        // Validate file type
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $file_type = mime_content_type($file['tmp_name']);
        
        if (!in_array($file_type, $allowed_types)) {
            return ['success' => false, 'message' => 'Invalid file type. Only JPEG, PNG, GIF, and WebP are allowed.'];
        }
        
        // Validate file size (max 2MB)
        if ($file['size'] > 2 * 1024 * 1024) {
            return ['success' => false, 'message' => 'File size too large. Maximum 2MB allowed.'];
        }
        
        $file_name = time() . '_' . uniqid() . '_' . preg_replace('/[^a-zA-Z0-9\._-]/', '', basename($file['name']));
        $target_path = $upload_dir . $file_name;
        
        if (move_uploaded_file($file['tmp_name'], $target_path)) {
            // Return web-accessible path
            $web_path = 'uploads/payment_methods/' . $file_name;
            return ['success' => true, 'file_path' => $web_path];
        } else {
            return ['success' => false, 'message' => 'Failed to upload image'];
        }
    }
    
    // Add new payment method
    public function addPaymentMethod($name, $account_number, $phone_number, $description, $type, $is_active = 1, $image_path = null, $country = '') {
        $country = trim((string) $country);
        if (strcasecmp($country, 'Global') === 0 || strcasecmp($country, 'All') === 0) {
            $country = '';
        }

        $stmt = $this->conn->prepare("SELECT id FROM payment_methods WHERE name = ? AND COALESCE(country, '') = ?");
        $stmt->bind_param("ss", $name, $country);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            return ['success' => false, 'message' => 'Payment method with this name already exists for this country'];
        }
        
        $stmt = $this->conn->prepare("
            INSERT INTO payment_methods (name, country, account_number, phone_number, description, type, image_path, is_active, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->bind_param("sssssssi", $name, $country, $account_number, $phone_number, $description, $type, $image_path, $is_active);
        
        if ($stmt->execute()) {
            $newId = (int) $stmt->insert_id;
            payment_methods_sync_bank($this->conn, $name, $country, $image_path, (int) $is_active);
            payment_methods_cache_bust();
            return ['success' => true, 'message' => 'Payment method added successfully', 'id' => $newId];
        }
        return ['success' => false, 'message' => 'Failed to add payment method: ' . $stmt->error];
    }
    
    // Update payment method
    public function updatePaymentMethod($id, $name, $account_number, $phone_number, $description, $type, $is_active, $image_path = null, $country = '', $source = '') {
        $country = trim((string) $country);
        if (strcasecmp($country, 'Global') === 0 || strcasecmp($country, 'All') === 0) {
            $country = '';
        }
        $source = strtolower(trim((string) $source));

        if ($source === 'bank') {
            if (!$image_path) {
                $imgStmt = $this->conn->prepare('SELECT logo FROM banks WHERE id = ? LIMIT 1');
                if ($imgStmt) {
                    $imgStmt->bind_param('i', $id);
                    $imgStmt->execute();
                    $imgRow = $imgStmt->get_result()->fetch_assoc();
                    $imgStmt->close();
                    $image_path = $imgRow['logo'] ?? '';
                }
            }
            $upd = $this->conn->prepare('UPDATE banks SET name = ?, country = ?, logo = ?, is_active = ? WHERE id = ?');
            if (!$upd) {
                return ['success' => false, 'message' => 'Failed to update payment method'];
            }
            $upd->bind_param('sssii', $name, $country, $image_path, $is_active, $id);
            $ok = $upd->execute();
            $upd->close();
            if ($ok) {
                payment_methods_cache_bust();
                return ['success' => true, 'message' => 'Payment method updated successfully'];
            }
            return ['success' => false, 'message' => 'Failed to update payment method'];
        }
        $country = trim((string) $country);
        if (strcasecmp($country, 'Global') === 0 || strcasecmp($country, 'All') === 0) {
            $country = '';
        }

        $stmt = $this->conn->prepare("SELECT id FROM payment_methods WHERE name = ? AND COALESCE(country, '') = ? AND id != ?");
        $stmt->bind_param("ssi", $name, $country, $id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            return ['success' => false, 'message' => 'Another payment method with this name already exists for this country'];
        }
        
        if ($image_path) {
            $stmt = $this->conn->prepare("
                UPDATE payment_methods 
                SET name = ?, country = ?, account_number = ?, phone_number = ?, description = ?, type = ?, image_path = ?, is_active = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->bind_param("sssssssii", $name, $country, $account_number, $phone_number, $description, $type, $image_path, $is_active, $id);
        } else {
            $stmt = $this->conn->prepare("
                UPDATE payment_methods 
                SET name = ?, country = ?, account_number = ?, phone_number = ?, description = ?, type = ?, is_active = ?, updated_at = NOW()
                WHERE id = ?
            ");
            $stmt->bind_param("ssssssii", $name, $country, $account_number, $phone_number, $description, $type, $is_active, $id);
        }
        
        if ($stmt->execute()) {
            if (!$image_path) {
                $imgStmt = $this->conn->prepare('SELECT image_path FROM payment_methods WHERE id = ? LIMIT 1');
                if ($imgStmt) {
                    $imgStmt->bind_param('i', $id);
                    $imgStmt->execute();
                    $imgRow = $imgStmt->get_result()->fetch_assoc();
                    $imgStmt->close();
                    $image_path = $imgRow['image_path'] ?? '';
                }
            }
            payment_methods_sync_bank($this->conn, $name, $country, $image_path, (int) $is_active);
            payment_methods_cache_bust();
            return ['success' => true, 'message' => 'Payment method updated successfully'];
        }
        return ['success' => false, 'message' => 'Failed to update payment method: ' . $stmt->error];
    }
    
    // Delete payment method
    public function deletePaymentMethod($id, $source = '') {
        $source = strtolower(trim((string) $source));
        if ($source === 'bank') {
            $used = $this->conn->prepare('SELECT id FROM withdrawal_requests WHERE bank_id = ? LIMIT 1');
            if ($used) {
                $used->bind_param('i', $id);
                $used->execute();
                $busy = $used->get_result()->num_rows > 0;
                $used->close();
                if ($busy) {
                    return ['success' => false, 'message' => 'Cannot delete payment method. It is being used in withdrawal requests.'];
                }
            }
            $del = $this->conn->prepare('DELETE FROM banks WHERE id = ?');
            $del->bind_param('i', $id);
            $ok = $del->execute();
            $del->close();
            payment_methods_cache_bust();
            return $ok
                ? ['success' => true, 'message' => 'Payment method deleted successfully']
                : ['success' => false, 'message' => 'Failed to delete payment method'];
        }
        // First get the image path to delete the file
        $stmt = $this->conn->prepare("SELECT name, country, image_path FROM payment_methods WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        $method = $result->num_rows > 0 ? $result->fetch_assoc() : [];
        
        if (!empty($method['image_path'])) {
            $imgFile = __DIR__ . '/' . ltrim((string) $method['image_path'], '/');
            if (is_file($imgFile)) {
                @unlink($imgFile);
            }
        }
        
        // Check if payment method is used in any withdrawal requests
        $stmt = $this->conn->prepare("SELECT id FROM withdrawal_requests WHERE payment_method_id = ? LIMIT 1");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            return ['success' => false, 'message' => 'Cannot delete payment method. It is being used in withdrawal requests.'];
        }
        
        // Delete payment method
        $stmt = $this->conn->prepare("DELETE FROM payment_methods WHERE id = ?");
        $stmt->bind_param("i", $id);
        
        if ($stmt->execute()) {
            payment_methods_sync_bank(
                $this->conn,
                (string) ($method['name'] ?? ''),
                (string) ($method['country'] ?? ''),
                (string) ($method['image_path'] ?? ''),
                0
            );
            payment_methods_cache_bust();
            return ['success' => true, 'message' => 'Payment method deleted successfully'];
        } else {
            return ['success' => false, 'message' => 'Failed to delete payment method'];
        }
    }
    
    // Toggle payment method status
    public function togglePaymentMethodStatus($id, $is_active, $source = '') {
        $source = strtolower(trim((string) $source));
        if ($source === 'bank') {
            $stmt = $this->conn->prepare('UPDATE banks SET is_active = ? WHERE id = ?');
            $stmt->bind_param('ii', $is_active, $id);
            $ok = $stmt->execute();
            $stmt->close();
            if ($ok) {
                payment_methods_cache_bust();
                $status = $is_active ? 'activated' : 'deactivated';
                return ['success' => true, 'message' => "Payment method {$status} successfully"];
            }
            return ['success' => false, 'message' => 'Failed to update payment method status'];
        }
        $stmt = $this->conn->prepare("UPDATE payment_methods SET is_active = ?, updated_at = NOW() WHERE id = ?");
        $stmt->bind_param("ii", $is_active, $id);
        
        if ($stmt->execute()) {
            $rowStmt = $this->conn->prepare('SELECT name, country, image_path FROM payment_methods WHERE id = ? LIMIT 1');
            $name = '';
            $country = '';
            $logo = '';
            if ($rowStmt) {
                $rowStmt->bind_param('i', $id);
                $rowStmt->execute();
                $row = $rowStmt->get_result()->fetch_assoc();
                $rowStmt->close();
                $name = (string) ($row['name'] ?? '');
                $country = (string) ($row['country'] ?? '');
                $logo = (string) ($row['image_path'] ?? '');
            }
            payment_methods_sync_bank($this->conn, $name, $country, $logo, (int) $is_active);
            payment_methods_cache_bust();
            $status = $is_active ? 'activated' : 'deactivated';
            return ['success' => true, 'message' => "Payment method {$status} successfully"];
        } else {
            return ['success' => false, 'message' => 'Failed to update payment method status'];
        }
    }
    
    // Get payment method by ID
    public function getPaymentMethod($id, $source = '') {
        $id = (int) $id;
        $source = strtolower(trim((string) $source));
        if ($source === 'bank' || $source === '') {
            $stmt = $this->conn->prepare('SELECT id, name, country, logo, COALESCE(is_active, 1) AS is_active FROM banks WHERE id = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('i', $id);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if ($row && ($source === 'bank' || $source === '')) {
                    return [
                        'id' => (int) $row['id'],
                        'bank_id' => (int) $row['id'],
                        'source' => 'bank',
                        'name' => (string) ($row['name'] ?? ''),
                        'country' => (string) ($row['country'] ?? ''),
                        'account_number' => '',
                        'phone_number' => '',
                        'description' => '',
                        'image_path' => (string) ($row['logo'] ?? ''),
                        'type' => 'mobile_wallet',
                        'is_active' => (int) ($row['is_active'] ?? 1),
                    ];
                }
            }
        }
        $stmt = $this->conn->prepare("SELECT * FROM payment_methods WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $row['source'] = 'payment_method';
            return $row;
        }
        return null;
    }
}

// Handle API requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw, true);
    if (!is_array($input)) {
        $input = $_POST;
    }
    $action = $input['action'] ?? $_POST['action'] ?? '';
    
    $paymentMethodsAPI = new PaymentMethodsAPI($conn);
    
    switch ($action) {
        case 'get_payment_methods':
            $methods = $paymentMethodsAPI->getPaymentMethods();
            echo json_encode(['success' => true, 'methods' => $methods], JSON_UNESCAPED_UNICODE);
            break;
            
        case 'get_payment_method':
            $id = $input['id'] ?? 0;
            $source = $input['source'] ?? '';
            $method = $paymentMethodsAPI->getPaymentMethod($id, $source);
            if ($method) {
                echo json_encode(['success' => true, 'method' => $method]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Payment method not found']);
            }
            break;
            
        case 'add_payment_method':
            $name = $input['name'] ?? '';
            $account_number = $input['account_number'] ?? '';
            $phone_number = $input['phone_number'] ?? '';
            $description = $input['description'] ?? '';
            $type = $input['type'] ?? 'mobile_wallet';
            $is_active = $input['is_active'] ?? 1;
            $image_path = $input['image_path'] ?? null;
            $country = $input['country'] ?? '';

            if (empty($name)) {
                echo json_encode([
                    'success' => false,
                    'message' => 'Payment method name is required'
                ]);
                break;
            }
            if (trim((string) $country) === '') {
                echo json_encode([
                    'success' => false,
                    'message' => 'Please select a country'
                ]);
                break;
            }

            $result = $paymentMethodsAPI->addPaymentMethod(
                $name,
                $account_number,
                $phone_number,
                $description,
                $type,
                $is_active,
                $image_path,
                $country
            );

            echo json_encode($result);
            break;
            
        case 'update_payment_method':
            $id = $input['id'] ?? 0;
            $name = $input['name'] ?? '';
            $account_number = $input['account_number'] ?? '';
            $phone_number = $input['phone_number'] ?? '';
            $description = $input['description'] ?? '';
            $type = $input['type'] ?? 'mobile_wallet';
            $is_active = $input['is_active'] ?? 1;
            $image_path = $input['image_path'] ?? null;
            $country = $input['country'] ?? '';
            
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid payment method ID']);
                break;
            }
            if (trim((string) $country) === '') {
                echo json_encode(['success' => false, 'message' => 'Please select a country']);
                break;
            }
            
            $result = $paymentMethodsAPI->updatePaymentMethod($id, $name, $account_number, $phone_number, $description, $type, $is_active, $image_path, $country, $input['source'] ?? '');
            echo json_encode($result);
            break;
            
        case 'delete_payment_method':
            $id = $input['id'] ?? 0;
            
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid payment method ID']);
                break;
            }
            
            $result = $paymentMethodsAPI->deletePaymentMethod($id, $input['source'] ?? '');
            echo json_encode($result);
            break;
            
        case 'toggle_status':
            $id = $input['id'] ?? 0;
            $is_active = $input['is_active'] ?? 0;
            
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid payment method ID']);
                break;
            }
            
            $result = $paymentMethodsAPI->togglePaymentMethodStatus($id, $is_active, $input['source'] ?? '');
            echo json_encode($result);
            break;
            
        case 'upload_image':
            if (isset($_FILES['image'])) {
                $result = $paymentMethodsAPI->uploadImage($_FILES['image']);
                echo json_encode($result);
            } else {
                echo json_encode(['success' => false, 'message' => 'No image file uploaded']);
            }
            break;
            
        default:
            echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
} else if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_payment_methods') {
    $paymentMethodsAPI = new PaymentMethodsAPI($conn);
    $methods = $paymentMethodsAPI->getPaymentMethods();
    echo json_encode(['success' => true, 'methods' => $methods], JSON_UNESCAPED_UNICODE);
}
?>