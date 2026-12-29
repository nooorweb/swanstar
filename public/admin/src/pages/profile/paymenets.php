<?php
session_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

// Ensure logged in
if (!isset($_SESSION['user_id'])) {
  header('Location: ../../../login/');
  exit();
}

head();
$pmApiUrl = (function_exists('admin_portal_api_base_url') ? rtrim(admin_portal_api_base_url(), '/') : '') . '/payment_methods_api.php';
$pmCountries = [
    'Afghanistan', 'Albania', 'Algeria', 'Andorra', 'Angola', 'Antigua and Barbuda', 'Argentina',
    'Armenia', 'Australia', 'Austria', 'Azerbaijan', 'Bahamas', 'Bahrain', 'Bangladesh', 'Barbados',
    'Belarus', 'Belgium', 'Belize', 'Benin', 'Bhutan', 'Bolivia', 'Bosnia and Herzegovina',
    'Botswana', 'Brazil', 'Brunei', 'Bulgaria', 'Burkina Faso', 'Burundi', 'Cabo Verde', 'Cambodia',
    'Cameroon', 'Canada', 'Central African Republic', 'Chad', 'Chile', 'China', 'Colombia', 'Comoros',
    'Congo', 'Costa Rica', 'Croatia', 'Cuba', 'Cyprus', 'Czech Republic', 'Denmark', 'Djibouti',
    'Dominica', 'Dominican Republic', 'Ecuador', 'Egypt', 'El Salvador', 'Equatorial Guinea',
    'Eritrea', 'Estonia', 'Eswatini', 'Ethiopia', 'Fiji', 'Finland', 'France', 'Gabon', 'Gambia',
    'Georgia', 'Germany', 'Ghana', 'Greece', 'Grenada', 'Guatemala', 'Guinea', 'Guinea-Bissau',
    'Guyana', 'Haiti', 'Honduras', 'Hungary', 'Iceland', 'India', 'Indonesia', 'Iran', 'Iraq',
    'Ireland', 'Israel', 'Italy', 'Jamaica', 'Japan', 'Jordan', 'Kazakhstan', 'Kenya', 'Kiribati',
    'Kuwait', 'Kyrgyzstan', 'Laos', 'Latvia', 'Lebanon', 'Lesotho', 'Liberia', 'Libya',
    'Liechtenstein', 'Lithuania', 'Luxembourg', 'Madagascar', 'Malawi', 'Malaysia', 'Maldives',
    'Mali', 'Malta', 'Marshall Islands', 'Mauritania', 'Mauritius', 'Mexico', 'Micronesia',
    'Moldova', 'Monaco', 'Mongolia', 'Montenegro', 'Morocco', 'Mozambique', 'Myanmar', 'Namibia',
    'Nauru', 'Nepal', 'Netherlands', 'New Zealand', 'Nicaragua', 'Niger', 'Nigeria', 'North Korea',
    'North Macedonia', 'Norway', 'Oman', 'Pakistan', 'Palau', 'Palestine', 'Panama',
    'Papua New Guinea', 'Paraguay', 'Peru', 'Philippines', 'Poland', 'Portugal', 'Qatar', 'Romania',
    'Russia', 'Rwanda', 'Saint Kitts and Nevis', 'Saint Lucia', 'Saint Vincent and the Grenadines',
    'Samoa', 'San Marino', 'Sao Tome and Principe', 'Saudi Arabia', 'Senegal', 'Serbia',
    'Seychelles', 'Sierra Leone', 'Singapore', 'Slovakia', 'Slovenia', 'Solomon Islands', 'Somalia',
    'South Africa', 'South Korea', 'South Sudan', 'Spain', 'Sri Lanka', 'Sudan', 'Suriname',
    'Sweden', 'Switzerland', 'Syria', 'Taiwan', 'Tajikistan', 'Tanzania', 'Thailand', 'Timor-Leste',
    'Togo', 'Tonga', 'Trinidad and Tobago', 'Tunisia', 'Turkey', 'Turkmenistan', 'Tuvalu', 'Uganda',
    'Ukraine', 'United Arab Emirates', 'United Kingdom', 'United States', 'Uruguay', 'Uzbekistan',
    'Vanuatu', 'Vatican City', 'Venezuela', 'Vietnam', 'Yemen', 'Zambia', 'Zimbabwe', 'Other',
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Methods Manager</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: Arial, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            overflow: hidden;
        }
        .header {
            background: #2d3748;
            color: white;
            padding: 20px;
            text-align: center;
        }
        .content {
            padding: 20px;
        }
        .section {
            margin-bottom: 30px;
        }
        .section-title {
            font-size: 1.5em;
            margin-bottom: 15px;
            color: #2d3748;
            border-bottom: 2px solid #e2e8f0;
            padding-bottom: 10px;
        }
        .form-group {
            margin-bottom: 15px;
        }
        label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
            color: #4a5568;
        }
        input, textarea, select {
            width: 100%;
            padding: 10px;
            border: 2px solid #e2e8f0;
            border-radius: 5px;
            font-size: 16px;
        }
        textarea {
            height: 80px;
            resize: vertical;
        }
        button {
            background: #4299e1;
            color: white;
            padding: 12px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
        }
        button:hover {
            background: #3182ce;
        }
        .btn-success { background: #48bb78; }
        .btn-success:hover { background: #38a169; }
        .btn-danger { background: #f56565; }
        .btn-danger:hover { background: #e53e3e; }
        .btn-warning { background: #ed8936; }
        .btn-warning:hover { background: #dd6b20; }
        .btn-info { background: #4299e1; }
        .btn-info:hover { background: #3182ce; }
        
        .methods-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        .method-card {
            border: 1px solid #e2e8f0;
            padding: 20px;
            border-radius: 8px;
            background: white;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            transition: transform 0.2s;
        }
        .method-card:hover {
            transform: translateY(-2px);
        }
        .method-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }
        .method-name {
            font-size: 1.2em;
            font-weight: bold;
            color: #2d3748;
        }
        .method-status {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: bold;
        }
        .status-active { background: #c6f6d5; color: #22543d; }
        .status-inactive { background: #fed7d7; color: #742a2a; }
        .method-image {
            width: 100%;
            height: 120px;
            object-fit: contain;
            background: #f7fafc;
            border-radius: 5px;
            margin-bottom: 10px;
            border: 1px solid #e2e8f0;
        }
        .method-details {
            margin: 10px 0;
        }
        .method-account, .method-phone {
            font-family: monospace;
            background: #f7fafc;
            padding: 8px;
            border-radius: 4px;
            margin: 5px 0;
        }
        .method-description {
            color: #718096;
            margin-bottom: 15px;
            font-size: 14px;
        }
        .method-type {
            display: inline-block;
            padding: 4px 8px;
            background: #e2e8f0;
            border-radius: 4px;
            font-size: 12px;
            color: #4a5568;
        }
        .method-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        .method-actions button {
            padding: 8px 12px;
            font-size: 14px;
            flex: 1;
        }
        .message {
            padding: 12px;
            margin: 10px 0;
            border-radius: 5px;
            text-align: center;
            font-weight: bold;
        }
        .success { background: #c6f6d5; color: #22543d; }
        .error { background: #fed7d7; color: #742a2a; }
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }
        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .checkbox-group input[type="checkbox"] {
            width: auto;
        }
        .image-upload {
            border: 2px dashed #e2e8f0;
            padding: 20px;
            text-align: center;
            border-radius: 5px;
            cursor: pointer;
            transition: border-color 0.3s;
        }
        .image-upload:hover {
            border-color: #4299e1;
        }
        .image-upload img {
            max-width: 100px;
            max-height: 100px;
            margin-bottom: 10px;
        }
        .image-preview {
            text-align: center;
            margin: 10px 0;
        }
        .image-preview img {
            max-width: 200px;
            max-height: 150px;
            border-radius: 5px;
            border: 1px solid #e2e8f0;
        }
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
        }
        .modal-content {
            position: absolute;
            top: 55%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: white;
            padding: 30px;
            border-radius: 10px;
            width: 90%;
            max-width: 500px;
            max-height: 75vh;
            overflow-y: auto;
        }
        .close-modal {
            position: absolute;
            top: 10px;
            right: 15px;
            font-size: 24px;
            cursor: pointer;
            color: #718096;
        }
        .close-modal:hover {
            color: #2d3748;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Payment Methods Manager</h1>
            <p>Add and manage payment methods for withdrawals</p>
        </div>
        
        <div class="content">
            <!-- Add Payment Method Form -->
            <div class="section">
                <h2 class="section-title">Add New Payment Method</h2>
                <div id="message"></div>
                
                <form id="addPaymentMethodForm">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="name">Payment Method Name *</label>
                            <input type="text" id="name" placeholder="e.g., JazzCash, EasyPaisa, UPI" required>
                        </div>
                        <div class="form-group">
                            <label for="country">Country *</label>
                            <select id="country" required>
                                <option value="">Select country</option>
                                <option value="Global">Global (all countries)</option>
                                <?php foreach ($pmCountries as $c): ?>
                                <option value="<?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($c); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Payment Method Image *</label>
                        <div class="image-upload" onclick="document.getElementById('imageInput').click()">
                            <div>📷 Click to upload image</div>
                            <small>JPEG, PNG, GIF, WebP (Max 2MB)</small>
                        </div>
                        <input type="file" id="imageInput" accept="image/*" style="display: none">
                        <div class="image-preview" id="imagePreview" style="display: none;">
                            <img id="previewImage" src="" alt="Preview">
                            <div><small>Click on upload area to change image</small></div>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn-success">Add Payment Method</button>
                </form>
            </div>
            
            <!-- Payment Methods List -->
            <div class="section">
                <h2 class="section-title">Available Payment Methods</h2>
                <div id="methodsList" class="methods-grid">
                    <!-- Payment methods will be loaded here -->
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Modal -->
    <div class="modal" id="editModal">
        <div class="modal-content">
            <span class="close-modal" onclick="closeEditModal()">&times;</span>
            <h2>Edit Payment Method</h2>
            <form id="editPaymentMethodForm">
                <input type="hidden" id="edit_id">
                <input type="hidden" id="edit_source">
                
                <div class="form-group">
                    <label for="edit_name">Payment Method Name *</label>
                    <input type="text" id="edit_name" required>
                </div>

                <div class="form-group">
                    <label for="edit_country">Country *</label>
                    <select id="edit_country" required>
                        <option value="">Select country</option>
                        <option value="Global">Global (all countries)</option>
                        <?php foreach ($pmCountries as $c): ?>
                        <option value="<?php echo htmlspecialchars($c, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($c); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Payment Method Image</label>
                    <div class="image-upload" onclick="document.getElementById('editImageInput').click()">
                        <div>📷 Click to upload image</div>
                        <small>JPEG, PNG, GIF, WebP (Max 2MB)</small>
                    </div>
                    <input type="file" id="editImageInput" accept="image/*" style="display: none">
                    <div class="image-preview" id="editImagePreview" style="display: none;">
                        <img id="editPreviewImage" src="" alt="Preview">
                        <div><small>Click on upload area to change image</small></div>
                    </div>
                </div>
                
                <div class="form-group">
                    <button type="submit" class="btn-success">Update Payment Method</button>
                    <button type="button" class="btn-danger" onclick="closeEditModal()">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const API_URL = <?php echo json_encode($pmApiUrl); ?>;
        const PUBLIC_BASE = API_URL.replace(/\/payment_methods_api\.php.*$/i, '/');
        let uploadedImagePath = null;
        let editUploadedImagePath = null;

        function methodImageUrl(path) {
            if (!path) return '';
            if (/^https?:\/\//i.test(path)) return path;
            return PUBLIC_BASE + String(path).replace(/^\/+/, '');
        }

        // Define functions first
        function previewImage(input) {
            const file = input.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const preview = document.getElementById('imagePreview');
                    const previewImg = document.getElementById('previewImage');
                    previewImg.src = e.target.result;
                    preview.style.display = 'block';
                    
                    // Upload image to server
                    uploadImage(file);
                }
                reader.readAsDataURL(file);
            }
        }
        
        function previewEditImage(input) {
            const file = input.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const preview = document.getElementById('editImagePreview');
                    const previewImg = document.getElementById('editPreviewImage');
                    previewImg.src = e.target.result;
                    preview.style.display = 'block';
                    
                    // Upload image to server
                    uploadEditImage(file);
                }
                reader.readAsDataURL(file);
            }
        }
        
        function uploadImage(file) {
            const formData = new FormData();
            formData.append('image', file);
            formData.append('action', 'upload_image');
            
            fetch(API_URL, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    uploadedImagePath = data.file_path;
                    showMessage('Image uploaded successfully', 'success');
                } else {
                    showMessage(data.message, 'error');
                    document.getElementById('imagePreview').style.display = 'none';
                    document.getElementById('imageInput').value = '';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showMessage('Error uploading image', 'error');
                document.getElementById('imagePreview').style.display = 'none';
                document.getElementById('imageInput').value = '';
            });
        }
        
        function uploadEditImage(file) {
            const formData = new FormData();
            formData.append('image', file);
            formData.append('action', 'upload_image');
            
            fetch(API_URL, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    editUploadedImagePath = data.file_path;
                    showMessage('Image uploaded successfully', 'success');
                } else {
                    showMessage(data.message, 'error');
                    document.getElementById('editImagePreview').style.display = 'none';
                    document.getElementById('editImageInput').value = '';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showMessage('Error uploading image', 'error');
                document.getElementById('editImagePreview').style.display = 'none';
                document.getElementById('editImageInput').value = '';
            });
        }
        
        function loadPaymentMethods() {
            fetch(`${API_URL}?action=get_payment_methods`)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    displayPaymentMethods(data.methods);
                } else {
                    showMessage('Failed to load payment methods', 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showMessage('Error loading payment methods', 'error');
            });
        }
        
        function displayPaymentMethods(methods) {
            const methodsList = document.getElementById('methodsList');
            
            if (!methods || methods.length === 0) {
                methodsList.innerHTML = '<p>No payment methods found. Add your first payment method above.</p>';
                return;
            }
            
            methodsList.innerHTML = methods.map(method => {
                const src = methodImageUrl(method.image_path);
                const imageHtml = src
                    ? `<img src="${src}" alt="${method.name}" class="method-image" onerror="this.style.display='none'">`
                    : `<div class="method-image" style="display: flex; align-items: center; justify-content: center; color: #718096;">No Image</div>`;
                const country = (method.country && method.country !== '') ? method.country : 'Global';
                const source = method.source || 'payment_method';
                return `
                    <div class="method-card">
                        ${imageHtml}
                        <div class="method-header">
                            <div class="method-name">${method.name}</div>
                            <span class="method-status status-${method.is_active ? 'active' : 'inactive'}">
                                ${method.is_active ? 'ACTIVE' : 'INACTIVE'}
                            </span>
                        </div>
                        <div class="method-type">${country}</div>
                        <div class="method-actions">
                            <button class="btn-info" onclick="editPaymentMethod(${method.id}, '${source}')">Edit</button>
                            <button class="btn-warning" onclick="toggleMethodStatus(${method.id}, ${method.is_active ? 0 : 1}, '${source}')">
                                ${method.is_active ? 'Deactivate' : 'Activate'}
                            </button>
                            <button class="btn-danger" onclick="deletePaymentMethod(${method.id}, '${source}')">Delete</button>
                        </div>
                    </div>
                `;
            }).join('');
        }
        
        function addPaymentMethod() {
            const name = document.getElementById('name').value.trim();
            const country = document.getElementById('country').value.trim();
            
            if (!name) {
                showMessage('Please fill in the payment method name', 'error');
                return;
            }
            if (!country) {
                showMessage('Please select a country', 'error');
                return;
            }
            
            fetch(API_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'add_payment_method',
                    name: name,
                    country: country,
                    account_number: '',
                    phone_number: '',
                    description: '',
                    type: 'mobile_wallet',
                    is_active: 1,
                    image_path: uploadedImagePath
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showMessage(data.message, 'success');
                    document.getElementById('addPaymentMethodForm').reset();
                    document.getElementById('imagePreview').style.display = 'none';
                    document.getElementById('imageInput').value = '';
                    uploadedImagePath = null;
                    loadPaymentMethods();
                } else {
                    showMessage(data.message, 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showMessage('Error adding payment method', 'error');
            });
        }
        
        function editPaymentMethod(id, source) {
            fetch(API_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'get_payment_method',
                    id: id,
                    source: source || ''
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const method = data.method;
                    document.getElementById('edit_id').value = method.id;
                    document.getElementById('edit_source').value = method.source || source || '';
                    document.getElementById('edit_name').value = method.name;
                    const countrySel = document.getElementById('edit_country');
                    const ctry = method.country && method.country !== '' ? method.country : 'Global';
                    countrySel.value = ctry;
                    if (countrySel.value !== ctry) {
                        const opt = document.createElement('option');
                        opt.value = ctry;
                        opt.textContent = ctry;
                        countrySel.appendChild(opt);
                        countrySel.value = ctry;
                    }
                    
                    const preview = document.getElementById('editImagePreview');
                    const previewImg = document.getElementById('editPreviewImage');
                    if (method.image_path) {
                        previewImg.src = methodImageUrl(method.image_path);
                        preview.style.display = 'block';
                    } else {
                        preview.style.display = 'none';
                    }
                    
                    editUploadedImagePath = method.image_path;
                    document.getElementById('editModal').style.display = 'block';
                } else {
                    showMessage(data.message, 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showMessage('Error loading payment method', 'error');
            });
        }
        
        function updatePaymentMethod() {
            const id = document.getElementById('edit_id').value;
            const source = document.getElementById('edit_source').value;
            const name = document.getElementById('edit_name').value.trim();
            const country = document.getElementById('edit_country').value.trim();
            
            if (!name) {
                showMessage('Please fill in the payment method name', 'error');
                return;
            }
            if (!country) {
                showMessage('Please select a country', 'error');
                return;
            }
            
            fetch(API_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'update_payment_method',
                    id: id,
                    source: source,
                    name: name,
                    country: country,
                    account_number: '',
                    phone_number: '',
                    description: '',
                    type: 'mobile_wallet',
                    is_active: 1,
                    image_path: editUploadedImagePath
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showMessage(data.message, 'success');
                    closeEditModal();
                    loadPaymentMethods();
                } else {
                    showMessage(data.message, 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showMessage('Error updating payment method', 'error');
            });
        }
        
        function closeEditModal() {
            document.getElementById('editModal').style.display = 'none';
            editUploadedImagePath = null;
        }
        
        function toggleMethodStatus(id, newStatus, source) {
            fetch(API_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'toggle_status',
                    id: id,
                    source: source || '',
                    is_active: newStatus
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showMessage(data.message, 'success');
                    loadPaymentMethods();
                } else {
                    showMessage(data.message, 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showMessage('Error updating payment method', 'error');
            });
        }
        
        function deletePaymentMethod(id, source) {
            if (!confirm('Are you sure you want to delete this payment method? This action cannot be undone.')) {
                return;
            }
            
            fetch(API_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'delete_payment_method',
                    id: id,
                    source: source || ''
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showMessage(data.message, 'success');
                    loadPaymentMethods();
                } else {
                    showMessage(data.message, 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showMessage('Error deleting payment method', 'error');
            });
        }
        
        function showMessage(message, type) {
            const messageDiv = document.getElementById('message');
            messageDiv.textContent = message;
            messageDiv.className = `message ${type}`;
            messageDiv.style.display = 'block';
            
            setTimeout(() => {
                messageDiv.style.display = 'none';
            }, 5000);
        }

        // Initialize when page loads
        document.addEventListener('DOMContentLoaded', function() {
            loadPaymentMethods();
            
            // Add form submit event listeners
            document.getElementById('addPaymentMethodForm').addEventListener('submit', function(e) {
                e.preventDefault();
                addPaymentMethod();
            });
            
            document.getElementById('editPaymentMethodForm').addEventListener('submit', function(e) {
                e.preventDefault();
                updatePaymentMethod();
            });
            
            // Add image input event listeners
            document.getElementById('imageInput').addEventListener('change', function(e) {
                previewImage(this);
            });
            
            document.getElementById('editImageInput').addEventListener('change', function(e) {
                previewEditImage(this);
            });
        });
    </script>
    
</body>
</html>

<?php
foot();
?>