<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

// Ensure the table exists
$create_table_query = "
    CREATE TABLE IF NOT EXISTS app_settings (
        setting_key VARCHAR(50) PRIMARY KEY,
        setting_value TEXT,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
";
$conn->query($create_table_query);

$message = '';
$message_type = '';

// Handle save request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $policy_value = $_POST['privacy_policy'] ?? '';
    
    $stmt = $conn->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES ('privacy_policy', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt->bind_param("ss", $policy_value, $policy_value);
    
    if ($stmt->execute()) {
        $message = "Privacy Policy updated successfully!";
        $message_type = "success";
    } else {
        $message = "Database error: " . $stmt->error;
        $message_type = "danger";
    }
    $stmt->close();
}

// Fetch current policy
$current_policy = '';
$stmt = $conn->prepare("SELECT setting_value FROM app_settings WHERE setting_key = 'privacy_policy'");
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $current_policy = $row['setting_value'];
}
$stmt->close();

head();
?>

<style>
.ck-editor__editable_inline {
    min-height: 400px;
    color: #333 !important;
}
</style>

<div class="d-flex justify-content-between align-items-center mb-4">
  <div>
    <h1 class="mb-1">Privacy Policy Settings</h1>
    <p class="text-muted mb-0">Update the Privacy Policy text shown on the website frontend.</p>
  </div>
</div>

<?php if (!empty($message)): ?>
<div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
  <?php echo htmlspecialchars($message); ?>
  <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<div class="card shadow-sm">
  <div class="card-header bg-dark text-white">
    <i class="mdi mdi-shield-account"></i> Edit Privacy Policy
  </div>
  <div class="card-body">
    <form method="POST" action="">
      <div class="mb-3">
        <label for="privacy_policy" class="form-label font-weight-bold">Policy Content</label>
        <textarea class="form-control" id="privacy_policy" name="privacy_policy" placeholder="Enter your privacy policy text here..."><?php echo htmlspecialchars($current_policy); ?></textarea>
      </div>
      
      <div class="d-flex justify-content-end mt-3">
        <button type="submit" class="btn btn-primary btn-lg">
          <i class="mdi mdi-content-save"></i> Save Changes
        </button>
      </div>
    </form>
  </div>
</div>

<!-- CKEditor 5 CDN -->
<script src="https://cdn.ckeditor.com/ckeditor5/40.0.0/classic/ckeditor.js"></script>
<script>
    ClassicEditor
        .create(document.querySelector('#privacy_policy'), {
            toolbar: [ 'heading', '|', 'bold', 'italic', 'link', 'bulletedList', 'numberedList', 'blockQuote', 'undo', 'redo' ]
        })
        .catch(error => {
            console.error(error);
        });
</script>

<?php foot(); ?>
