<?php
/**
 * Swan Star — staff application (admin/manager) helper.
 */

require_once __DIR__ . '/shaheen_public_url.php';

const STAFF_APP_UPLOAD_DIR = 'uploads/staff_applications';
const STAFF_APP_MAX_BYTES = 8 * 1024 * 1024; // 8MB per file
const STAFF_APP_ALLOWED_EXT = ['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif'];

const STAFF_APP_ROLES = [
    'manager' => 'Manager',
    'assistant_manager' => 'Assistant Manager',
    'south_asia_head' => 'South Asia Head',
    'gulf_countries_head' => 'Gulf Countries Head',
    'admin' => 'Admin',
    'super_admin' => 'Super Admin',
    'company_assistant' => 'Company Assistant',
    'cs_leader' => 'CS Leader',
    'customer_service' => 'Customer Service',
    'event_leader' => 'Event Leader',
    'global_coins_seller' => 'Global Coins Seller',
];

function staff_app_json(int $code, array $payload): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    exit;
}

function ensure_staff_applications_schema(mysqli $conn): void
{
    static $done = false;
    if ($done) {
        return;
    }

    $conn->query("
        CREATE TABLE IF NOT EXISTS staff_applications (
            id INT NOT NULL AUTO_INCREMENT,
            applicant_name VARCHAR(150) NOT NULL,
            applicant_email VARCHAR(190) NOT NULL,
            app_user_id VARCHAR(50) NOT NULL,
            country VARCHAR(100) NOT NULL,
            whatsapp VARCHAR(100) NOT NULL,
            role_requested VARCHAR(80) NOT NULL,
            id_front_path VARCHAR(500) NOT NULL,
            id_back_path VARCHAR(500) NOT NULL,
            photo_verification_path VARCHAR(500) NOT NULL,
            had_form_issue TINYINT(1) NOT NULL DEFAULT 0,
            form_issue_details TEXT NULL,
            status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
            reviewed_by INT NULL,
            review_note TEXT NULL,
            reviewed_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_staff_app_status (status),
            KEY idx_staff_app_user (app_user_id),
            KEY idx_staff_app_created (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $emailColumn = $conn->query("SHOW COLUMNS FROM staff_applications LIKE 'applicant_email'");
    if ($emailColumn && $emailColumn->num_rows === 0) {
        $conn->query("
            ALTER TABLE staff_applications
            ADD COLUMN applicant_email VARCHAR(190) NOT NULL DEFAULT '' AFTER applicant_name
        ");
    }

    $done = true;
}

function staff_app_upload_base_dir(): string
{
    return __DIR__ . '/' . STAFF_APP_UPLOAD_DIR;
}

function staff_app_save_upload(array $file, int $applicationId, string $label): string
{
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload failed for ' . $label);
    }
    if (($file['size'] ?? 0) > STAFF_APP_MAX_BYTES) {
        throw new RuntimeException($label . ' must be under 8MB');
    }

    $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
    if (!in_array($ext, STAFF_APP_ALLOWED_EXT, true)) {
        throw new RuntimeException($label . ': only JPG, PNG, WEBP allowed');
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
    if ($finfo) {
        finfo_close($finfo);
    }
    $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif'];
    if ($mime && !in_array($mime, $allowedMimes, true)) {
        throw new RuntimeException($label . ': invalid image file');
    }

    $folder = staff_app_upload_base_dir() . '/' . $applicationId;
    if (!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder)) {
        throw new RuntimeException('Could not create upload folder');
    }

    $safeLabel = preg_replace('/[^a-z0-9_]+/i', '_', $label);
    $filename = $safeLabel . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $target = $folder . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $target)) {
        throw new RuntimeException('Could not save ' . $label);
    }

    return STAFF_APP_UPLOAD_DIR . '/' . $applicationId . '/' . $filename;
}

function staff_app_public_path(?string $relative): ?string
{
    if ($relative === null || $relative === '') {
        return null;
    }
    return shaheen_public_url($relative);
}

function staff_app_is_super_admin(): bool
{
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

function staff_app_require_super_admin(): void
{
    if (!isset($_SESSION['user_id']) || !staff_app_is_super_admin()) {
        staff_app_json(403, [
            'status' => 'error',
            'message' => 'Only Super Admin can access staff applications',
        ]);
    }
}

function staff_app_map_row(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'applicant_name' => $row['applicant_name'],
        'applicant_email' => $row['applicant_email'] ?? '',
        'app_user_id' => $row['app_user_id'],
        'country' => $row['country'],
        'whatsapp' => $row['whatsapp'],
        'role_requested' => $row['role_requested'],
        'role_label' => STAFF_APP_ROLES[$row['role_requested']] ?? $row['role_requested'],
        'id_front_url' => staff_app_public_path($row['id_front_path']),
        'id_back_url' => staff_app_public_path($row['id_back_path']),
        'photo_verification_url' => staff_app_public_path($row['photo_verification_path']),
        'had_form_issue' => (int) $row['had_form_issue'],
        'form_issue_details' => $row['form_issue_details'],
        'status' => $row['status'],
        'reviewed_by' => $row['reviewed_by'] !== null ? (int) $row['reviewed_by'] : null,
        'review_note' => $row['review_note'],
        'reviewed_at' => $row['reviewed_at'],
        'created_at' => $row['created_at'],
    ];
}

function staff_app_brand_label(): string
{
    $path = str_replace('\\', '/', __DIR__);
    if (strpos($path, 'oniza-voice') !== false) {
        return 'Swan Star';
    }
    return 'Swan Star Chat Room';
}

function staff_app_rules_html(): string
{
    $brand = staff_app_brand_label();
    return <<<HTML
<div class="rules-block">
<h2>{$brand}</h2>
<p class="subtitle">Official Administration &amp; Management Rules</p>

<h3>Administration Hierarchy</h3>
<p style="margin:0 0 10px;color:#6b7a94;font-size:0.85rem;">Roles and authority structure</p>
<p><strong>1. Super Admin</strong></p>
<ul>
<li>Highest authority in the application.</li>
<li>Full control over users, rooms, moderators, and system settings.</li>
<li>Can appoint or remove Admins and Managers.</li>
<li>Authority to suspend, ban, or restore accounts.</li>
</ul>
<p><strong>2. Admin</strong></p>
<ul>
<li>Manages users, rooms, and moderators.</li>
<li>Reviews reports and takes action per platform policies.</li>
<li>Can recommend suspensions; reports major incidents to Super Admin.</li>
</ul>
<p><strong>3. Manager</strong></p>
<ul>
<li>Supervises daily room activities.</li>
<li>Assists users and moderators.</li>
<li>Monitors community guidelines; reports violations to Admins.</li>
</ul>

<h3>General Rules</h3>
<ul>
<li>Respect all users regardless of background.</li>
<li>Harassment, abuse, threats, hate speech, and bullying are prohibited.</li>
<li>Illegal or inappropriate content is forbidden.</li>
<li>Administrators must act fairly; abuse of power leads to removal.</li>
</ul>

<h3>Suspension &amp; Ban Policy</h3>
<ul>
<li>First violation: Warning.</li>
<li>Repeated violations: Temporary suspension.</li>
<li>Serious violations: Permanent ban without prior notice.</li>
<li>Super Admin decisions are final in critical cases.</li>
</ul>

<h3>Privacy &amp; Security</h3>
<ul>
<li>User information must remain confidential.</li>
<li>Administrative access must not be shared.</li>
<li>Unauthorized access to accounts or data is prohibited.</li>
</ul>

<h3>Agreement</h3>
<p>By submitting this application, you agree to comply with all platform rules, policies, and community standards established by {$brand}.</p>
</div>
HTML;
}
