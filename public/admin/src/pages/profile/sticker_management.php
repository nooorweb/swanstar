<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: ../../../login/');
    exit();
}

if (!check_access('sticker_management')) {
    head();
    echo '<div class="alert alert-danger">You do not have permission to access Sticker Management.</div>';
    foot();
    exit();
}

$publicRoot = realpath(__DIR__ . '/../../../..') ?: dirname(dirname(dirname(dirname(__DIR__))));
$uploadDir = $publicRoot . '/uploads/stickers';
$uploadWebPath = '/uploads/stickers';
$message = '';
$messageType = 'info';
$uploadedBy = (int) ($_SESSION['user_id'] ?? 0);

if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}

include_once $publicRoot . '/sticker_schema.php';
include_once $publicRoot . '/api_cache_helper.php';
ensure_sticker_schema($conn);
// NORMALIZE_STICKER_CAT_NAMES
@$conn->query("UPDATE sticker_categories SET category_name = name WHERE (category_name IS NULL OR TRIM(category_name) = '') AND name IS NOT NULL AND TRIM(name) <> ''");
@$conn->query("UPDATE stickers SET sticker_name = name WHERE (sticker_name IS NULL OR TRIM(sticker_name) = '') AND name IS NOT NULL AND TRIM(name) <> ''");
@$conn->query("UPDATE stickers SET is_active = 1 WHERE is_active IS NULL OR is_active = 0 AND id > 0 AND 1=0");


$conn->query("
CREATE TABLE IF NOT EXISTS sticker_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    category_name VARCHAR(255) NOT NULL,
    file_path TEXT NOT NULL,
    original_filename VARCHAR(255) DEFAULT NULL,
    mime_type VARCHAR(191) DEFAULT NULL,
    file_extension VARCHAR(40) DEFAULT NULL,
    file_size BIGINT DEFAULT 0,
    uploaded_by INT DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_category_name (category_name),
    INDEX idx_category_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$conn->query("
CREATE TABLE IF NOT EXISTS stickers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    category_id INT NOT NULL DEFAULT 0,
    sticker_name VARCHAR(255) NOT NULL,
    file_path TEXT NOT NULL,
    original_filename VARCHAR(255) DEFAULT NULL,
    mime_type VARCHAR(191) DEFAULT NULL,
    file_extension VARCHAR(40) DEFAULT NULL,
    file_size BIGINT DEFAULT 0,
    uploaded_by INT DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_sticker_name (sticker_name),
    INDEX idx_category_id (category_id),
    INDEX idx_is_active (is_active),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$categoryIdColumnCheck = $conn->query("SHOW COLUMNS FROM stickers LIKE 'category_id'");
if ($categoryIdColumnCheck && $categoryIdColumnCheck->num_rows === 0) {
    $conn->query("ALTER TABLE stickers ADD COLUMN category_id INT NOT NULL DEFAULT 0 AFTER id");
}

function sm_format_bytes($bytes): string
{
    $bytes = (float) $bytes;
    if ($bytes <= 0) {
        return '0 B';
    }

    $units = ['B', 'KB', 'MB', 'GB'];
    $power = min((int) floor(log($bytes, 1024)), count($units) - 1);
    $value = $bytes / (1024 ** $power);
    return number_format($value, $power === 0 ? 0 : 2) . ' ' . $units[$power];
}

function sm_build_filename(string $prefix, string $originalName): string
{
    $extension = strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));
    $extension = preg_replace('/[^a-z0-9]/', '', $extension);
    $suffix = $extension !== '' ? '.' . $extension : '';
    return $prefix . '_' . time() . '_' . bin2hex(random_bytes(4)) . $suffix;
}

function sm_preview_html(array $row, string $nameField = 'sticker_name'): string
{
    $filePath = htmlspecialchars((string) ($row['file_path'] ?? ''), ENT_QUOTES, 'UTF-8');
    $mimeType = (string) ($row['mime_type'] ?? '');
    $name = htmlspecialchars((string) ($row[$nameField] ?? 'Preview'), ENT_QUOTES, 'UTF-8');

    if ($filePath === '') {
        return '<span class="text-muted">No file</span>';
    }

    if (strpos($mimeType, 'image/') === 0) {
        return '<img src="' . $filePath . '" alt="' . $name . '" style="width:72px;height:72px;object-fit:contain;border-radius:12px;background:#f8f9fa;border:1px solid #e5e7eb;padding:6px;">';
    }

    if (strpos($mimeType, 'video/') === 0) {
        return '<video src="' . $filePath . '" style="width:96px;height:72px;border-radius:12px;background:#000;" controls muted playsinline></video>';
    }

    if (strpos($mimeType, 'audio/') === 0) {
        return '<audio src="' . $filePath . '" controls style="width:150px;"></audio>';
    }

    return '<a class="btn btn-sm btn-outline-primary" href="' . $filePath . '" target="_blank" rel="noopener">Open File</a>';
}

function sm_remove_uploaded_file(string $publicRoot, string $relativePath, string $uploadWebPath): void
{
    if ($relativePath === '' || strpos($relativePath, $uploadWebPath . '/') !== 0) {
        return;
    }

    $absolutePath = $publicRoot . $relativePath;
    if (is_file($absolutePath)) {
        @unlink($absolutePath);
    }
}

function sm_upload_file(
    string $fieldName,
    string $uploadDir,
    string $uploadWebPath,
    string $prefix,
    bool $required,
    ?string &$error
): ?array {
    $error = null;

    if (
        empty($_FILES[$fieldName]['name']) ||
        !isset($_FILES[$fieldName]['tmp_name']) ||
        !is_uploaded_file($_FILES[$fieldName]['tmp_name'])
    ) {
        if ($required) {
            $error = 'Please choose a file to upload.';
        }
        return null;
    }

    if ((int) ($_FILES[$fieldName]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $error = 'File upload failed. Please try again.';
        return null;
    }

    if (!is_dir($uploadDir) || !is_writable($uploadDir)) {
        $error = 'Upload directory is not writable.';
        return null;
    }

    $originalName = (string) $_FILES[$fieldName]['name'];
    $storedFileName = sm_build_filename($prefix, $originalName);
    $targetPath = $uploadDir . '/' . $storedFileName;
    $filePath = $uploadWebPath . '/' . $storedFileName;
    $providedMimeType = (string) ($_FILES[$fieldName]['type'] ?? 'application/octet-stream');
    $detectedMimeType = @mime_content_type((string) $_FILES[$fieldName]['tmp_name']);
    $mimeType = $detectedMimeType ?: $providedMimeType;
    $extension = strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));
    $extension = preg_replace('/[^a-z0-9]/', '', $extension);
    $fileSize = (int) ($_FILES[$fieldName]['size'] ?? 0);

    if (!move_uploaded_file((string) $_FILES[$fieldName]['tmp_name'], $targetPath)) {
        $error = 'Failed to move the uploaded file.';
        return null;
    }

    @chmod($targetPath, 0644);

    return [
        'file_path' => $filePath,
        'original_filename' => $originalName,
        'mime_type' => $mimeType ?: 'application/octet-stream',
        'file_extension' => $extension,
        'file_size' => $fileSize,
    ];
}

function sm_fetch_categories(mysqli $conn): array
{
    $items = [];
    $sql = "
        SELECT
            c.id,
            c.category_name,
            c.file_path,
            c.original_filename,
            c.mime_type,
            c.file_extension,
            c.file_size,
            c.created_at,
            (SELECT username FROM admins a WHERE a.id = c.uploaded_by LIMIT 1) AS uploaded_by_name,
            (SELECT COUNT(*) FROM stickers s WHERE s.category_id = c.id AND s.is_active = 1) AS sticker_count
        FROM sticker_categories c
        WHERE c.is_active = 1
        ORDER BY c.id DESC
    ";
    $result = $conn->query($sql);
    if (!$result) {
        error_log('sm_fetch_categories SQL error: ' . $conn->error);
        $sql = "
            SELECT
                c.id,
                c.category_name,
                c.file_path,
                c.original_filename,
                c.mime_type,
                c.file_extension,
                c.file_size,
                c.created_at,
                NULL AS uploaded_by_name,
                0 AS sticker_count
            FROM sticker_categories c
            WHERE c.is_active = 1
            ORDER BY c.id DESC
        ";
        $result = $conn->query($sql);
    }
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            if ((!isset($row['category_name']) || trim((string)$row['category_name']) === '') && isset($row['name'])) {
                $row['category_name'] = $row['name'];
            }
            $items[] = $row;
        }
    }
    return $items;
}

function sm_fetch_stickers(mysqli $conn): array
{
    $items = [];
    $sql = "
        SELECT
            s.id,
            s.category_id,
            s.sticker_name,
            s.file_path,
            s.original_filename,
            s.mime_type,
            s.file_extension,
            s.file_size,
            s.created_at,
            a.username AS uploaded_by_name,
            COALESCE(c.category_name, 'Uncategorized') AS category_name
        FROM stickers s
        LEFT JOIN admins a ON a.id = s.uploaded_by
        LEFT JOIN sticker_categories c ON c.id = s.category_id
        WHERE s.is_active = 1
        ORDER BY s.id DESC
    ";

    $result = $conn->query($sql);
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $items[] = $row;
        }
    }

    return $items;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));

    if ($action === 'save_category') {
        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $categoryName = trim((string) ($_POST['category_name'] ?? ''));

        if ($categoryName === '') {
            $message = 'Category name is required.';
            $messageType = 'danger';
        } else {
            $existingCategory = null;
            if ($categoryId > 0) {
                $stmt = $conn->prepare("SELECT * FROM sticker_categories WHERE id = ? LIMIT 1");
                $stmt->bind_param('i', $categoryId);
                $stmt->execute();
                $result = $stmt->get_result();
                $existingCategory = $result ? $result->fetch_assoc() : null;
                $stmt->close();

                if (!$existingCategory) {
                    $message = 'Category not found.';
                    $messageType = 'warning';
                }
            }
        }

        if ($message === '') {
            $uploadError = null;
            $upload = sm_upload_file(
                'category_file',
                $uploadDir,
                $uploadWebPath,
                'sticker_category',
                $categoryId <= 0,
                $uploadError
            );

            if ($uploadError !== null) {
                $message = $uploadError;
                $messageType = 'danger';
            } elseif ($categoryId > 0) {
                $newFilePath = $upload['file_path'] ?? ($existingCategory['file_path'] ?? '');
                $newOriginalName = $upload['original_filename'] ?? ($existingCategory['original_filename'] ?? '');
                $newMimeType = $upload['mime_type'] ?? ($existingCategory['mime_type'] ?? '');
                $newExtension = $upload['file_extension'] ?? ($existingCategory['file_extension'] ?? '');
                $newFileSize = (int) ($upload['file_size'] ?? ($existingCategory['file_size'] ?? 0));

                $stmt = $conn->prepare("
                    UPDATE sticker_categories
                    SET category_name = ?, name = ?, file_path = ?, original_filename = ?, mime_type = ?, file_extension = ?, file_size = ?
                    WHERE id = ?
                ");
                $stmt->bind_param(
                    'ssssssii',
                    $categoryName,
                    $categoryName,
                    $newFilePath,
                    $newOriginalName,
                    $newMimeType,
                    $newExtension,
                    $newFileSize,
                    $categoryId
                );

                if ($stmt->execute()) {
                    if ($upload && !empty($existingCategory['file_path'])) {
                        sm_remove_uploaded_file($publicRoot, (string) $existingCategory['file_path'], $uploadWebPath);
                    }
                    if (function_exists('api_cache_stickers_bust')) { api_cache_stickers_bust(); }
                    $message = 'Category updated successfully.';
                    $messageType = 'success';
                } else {
                    if ($upload) {
                        sm_remove_uploaded_file($publicRoot, (string) $upload['file_path'], $uploadWebPath);
                    }
                    $message = 'Failed to update category.';
                    $messageType = 'danger';
                }
                $stmt->close();
            } else {
                if (!$upload) {
                    $message = 'Category file is required.';
                    $messageType = 'danger';
                } else {
                    $stmt = $conn->prepare("
                        INSERT INTO sticker_categories
                            (category_name, name, file_path, original_filename, mime_type, file_extension, file_size, uploaded_by, is_active)
                        VALUES
                            (?, ?, ?, ?, ?, ?, ?, ?, 1)
                    ");
                    $stmt->bind_param(
                        'ssssssii',
                        $categoryName,
                        $categoryName,
                        $upload['file_path'],
                        $upload['original_filename'],
                        $upload['mime_type'],
                        $upload['file_extension'],
                        $upload['file_size'],
                        $uploadedBy
                    );

                    if ($stmt->execute()) {
                        if (function_exists('api_cache_stickers_bust')) { api_cache_stickers_bust(); }
                        $message = 'Category added successfully.';
                        $messageType = 'success';
                    } else {
                        sm_remove_uploaded_file($publicRoot, (string) $upload['file_path'], $uploadWebPath);
                        $message = 'Failed to save category.';
                        $messageType = 'danger';
                    }
                    $stmt->close();
                }
            }
        }
    } elseif ($action === 'delete_category') {
        $categoryId = (int) ($_POST['category_id'] ?? 0);

        if ($categoryId <= 0) {
            $message = 'Invalid category selected.';
            $messageType = 'danger';
        } else {
            $countStmt = $conn->prepare("SELECT COUNT(*) AS total FROM stickers WHERE category_id = ? AND is_active = 1");
            $countStmt->bind_param('i', $categoryId);
            $countStmt->execute();
            $countResult = $countStmt->get_result();
            $stickerCount = (int) (($countResult ? $countResult->fetch_assoc()['total'] : 0) ?? 0);
            $countStmt->close();

            if ($stickerCount > 0) {
                $message = 'Delete the stickers inside this category first.';
                $messageType = 'warning';
            } else {
                $stmt = $conn->prepare("SELECT file_path FROM sticker_categories WHERE id = ? LIMIT 1");
                $stmt->bind_param('i', $categoryId);
                $stmt->execute();
                $result = $stmt->get_result();
                $category = $result ? $result->fetch_assoc() : null;
                $stmt->close();

                if (!$category) {
                    $message = 'Category not found.';
                    $messageType = 'warning';
                } else {
                    $deleteStmt = $conn->prepare("DELETE FROM sticker_categories WHERE id = ?");
                    $deleteStmt->bind_param('i', $categoryId);

                    if ($deleteStmt->execute()) {
                        sm_remove_uploaded_file($publicRoot, (string) ($category['file_path'] ?? ''), $uploadWebPath);
                        if (function_exists('api_cache_stickers_bust')) { api_cache_stickers_bust(); }
                        $message = 'Category deleted successfully.';
                        $messageType = 'success';
                    } else {
                        $message = 'Failed to delete category.';
                        $messageType = 'danger';
                    }
                    $deleteStmt->close();
                }
            }
        }
    } elseif ($action === 'save_sticker') {
        $stickerId = (int) ($_POST['sticker_id'] ?? 0);
        $categoryId = (int) ($_POST['category_id'] ?? 0);
        $stickerName = trim((string) ($_POST['sticker_name'] ?? ''));
        $legacyCategoryName = 'default';

        if ($categoryId <= 0) {
            $message = 'Please choose a category first.';
            $messageType = 'danger';
        } elseif ($stickerName === '') {
            $message = 'Sticker name is required.';
            $messageType = 'danger';
        } else {
            $categoryStmt = $conn->prepare("SELECT id, category_name FROM sticker_categories WHERE id = ? AND is_active = 1 LIMIT 1");
            $categoryStmt->bind_param('i', $categoryId);
            $categoryStmt->execute();
            $categoryResult = $categoryStmt->get_result();
            $categoryRow = $categoryResult ? $categoryResult->fetch_assoc() : null;
            $categoryExists = !empty($categoryRow);
            $legacyCategoryName = trim((string) ($categoryRow['category_name'] ?? '')) ?: 'default';
            $categoryStmt->close();

            if (!$categoryExists) {
                $message = 'Selected category not found.';
                $messageType = 'danger';
            }
        }

        $existingSticker = null;
        if ($message === '' && $stickerId > 0) {
            $stmt = $conn->prepare("SELECT * FROM stickers WHERE id = ? LIMIT 1");
            $stmt->bind_param('i', $stickerId);
            $stmt->execute();
            $result = $stmt->get_result();
            $existingSticker = $result ? $result->fetch_assoc() : null;
            $stmt->close();

            if (!$existingSticker) {
                $message = 'Sticker not found.';
                $messageType = 'warning';
            }
        }

        if ($message === '') {
            $uploadError = null;
            $upload = sm_upload_file(
                'sticker_file',
                $uploadDir,
                $uploadWebPath,
                'sticker',
                $stickerId <= 0,
                $uploadError
            );

            if ($uploadError !== null) {
                $message = $uploadError;
                $messageType = 'danger';
            } elseif ($stickerId > 0) {
                $newFilePath = $upload['file_path'] ?? ($existingSticker['file_path'] ?? '');
                $newOriginalName = $upload['original_filename'] ?? ($existingSticker['original_filename'] ?? '');
                $newMimeType = $upload['mime_type'] ?? ($existingSticker['mime_type'] ?? '');
                $newExtension = $upload['file_extension'] ?? ($existingSticker['file_extension'] ?? '');
                $newFileSize = (int) ($upload['file_size'] ?? ($existingSticker['file_size'] ?? 0));

                $stmt = $conn->prepare("
                    UPDATE stickers
                    SET category_id = ?, sticker_name = ?, file_path = ?, original_filename = ?, mime_type = ?, file_extension = ?, file_size = ?,
                        name = ?, category = ?, image_url = ?, file_type = ?
                    WHERE id = ?
                ");
                $stmt->bind_param(
                    'isssssissssi',
                    $categoryId,
                    $stickerName,
                    $newFilePath,
                    $newOriginalName,
                    $newMimeType,
                    $newExtension,
                    $newFileSize,
                    $stickerName,
                    $legacyCategoryName,
                    $newFilePath,
                    $newExtension,
                    $stickerId
                );

                if ($stmt->execute()) {
                    if ($upload && !empty($existingSticker['file_path'])) {
                        sm_remove_uploaded_file($publicRoot, (string) $existingSticker['file_path'], $uploadWebPath);
                    }
                    if (function_exists('api_cache_stickers_bust')) { api_cache_stickers_bust(); }
                    $message = 'Sticker updated successfully.';
                    $messageType = 'success';
                } else {
                    if ($upload) {
                        sm_remove_uploaded_file($publicRoot, (string) $upload['file_path'], $uploadWebPath);
                    }
                    $message = 'Failed to update sticker.';
                    $messageType = 'danger';
                }
                $stmt->close();
            } else {
                if (!$upload) {
                    $message = 'Please choose a sticker file to upload.';
                    $messageType = 'danger';
                } else {
                    $stmt = $conn->prepare("
                        INSERT INTO stickers
                            (category_id, sticker_name, file_path, original_filename, mime_type, file_extension, file_size, uploaded_by, is_active,
                             name, category, image_url, file_type)
                        VALUES
                            (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, ?)
                    ");
                    $stmt->bind_param(
                        'isssssiissss',
                        $categoryId,
                        $stickerName,
                        $upload['file_path'],
                        $upload['original_filename'],
                        $upload['mime_type'],
                        $upload['file_extension'],
                        $upload['file_size'],
                        $uploadedBy,
                        $stickerName,
                        $legacyCategoryName,
                        $upload['file_path'],
                        $upload['file_extension']
                    );

                    if ($stmt->execute()) {
                        if (function_exists('api_cache_stickers_bust')) { api_cache_stickers_bust(); }
                        $message = 'Sticker uploaded successfully.';
                        $messageType = 'success';
                    } else {
                        sm_remove_uploaded_file($publicRoot, (string) $upload['file_path'], $uploadWebPath);
                        $message = 'Failed to save sticker.';
                        $messageType = 'danger';
                    }
                    $stmt->close();
                }
            }
        }
    } elseif ($action === 'delete_sticker') {
        $stickerId = (int) ($_POST['sticker_id'] ?? 0);

        if ($stickerId <= 0) {
            $message = 'Invalid sticker selected.';
            $messageType = 'danger';
        } else {
            $stmt = $conn->prepare("SELECT file_path FROM stickers WHERE id = ? LIMIT 1");
            $stmt->bind_param('i', $stickerId);
            $stmt->execute();
            $result = $stmt->get_result();
            $sticker = $result ? $result->fetch_assoc() : null;
            $stmt->close();

            if (!$sticker) {
                $message = 'Sticker not found.';
                $messageType = 'warning';
            } else {
                $deleteStmt = $conn->prepare("DELETE FROM stickers WHERE id = ?");
                $deleteStmt->bind_param('i', $stickerId);

                if ($deleteStmt->execute()) {
                    sm_remove_uploaded_file($publicRoot, (string) ($sticker['file_path'] ?? ''), $uploadWebPath);
                    if (function_exists('api_cache_stickers_bust')) { api_cache_stickers_bust(); }
                    $message = 'Sticker deleted successfully.';
                    $messageType = 'success';
                } else {
                    $message = 'Failed to delete sticker.';
                    $messageType = 'danger';
                }
                $deleteStmt->close();
            }
        }
    }
}

$categories = sm_fetch_categories($conn);
$stickers = sm_fetch_stickers($conn);

$editingCategoryId = (int) ($_GET['edit_category'] ?? 0);
$editingStickerId = (int) ($_GET['edit_sticker'] ?? 0);
$editingCategory = null;
$editingSticker = null;

foreach ($categories as $row) {
    if ((int) ($row['id'] ?? 0) === $editingCategoryId) {
        $editingCategory = $row;
        break;
    }
}

foreach ($stickers as $row) {
    if ((int) ($row['id'] ?? 0) === $editingStickerId) {
        $editingSticker = $row;
        break;
    }
}

head();

// Fetch AFTER layout bootstrap so nothing in head()/includes can wipe list vars.
$smCategories = sm_fetch_categories($conn);
$smStickers = sm_fetch_stickers($conn);
if (empty($smCategories)) {
    $fallbackCats = $conn->query("SELECT id, category_name, file_path, original_filename, mime_type, file_extension, file_size, created_at, 0 AS sticker_count FROM sticker_categories WHERE is_active = 1 ORDER BY id DESC");
    if ($fallbackCats) {
        while ($row = $fallbackCats->fetch_assoc()) {
            $cntRes = $conn->query('SELECT COUNT(*) AS c FROM stickers WHERE category_id = ' . (int) $row['id'] . ' AND is_active = 1');
            $row['sticker_count'] = $cntRes ? (int) $cntRes->fetch_assoc()['c'] : 0;
            $smCategories[] = $row;
        }
    }
}
if (empty($smStickers)) {
    $fallbackStickers = $conn->query("SELECT s.id, s.category_id, s.sticker_name, s.file_path, s.original_filename, s.mime_type, s.file_extension, s.file_size, s.created_at, COALESCE(c.category_name, 'Uncategorized') AS category_name FROM stickers s LEFT JOIN sticker_categories c ON c.id = s.category_id WHERE s.is_active = 1 ORDER BY s.id DESC");
    if ($fallbackStickers) {
        while ($row = $fallbackStickers->fetch_assoc()) {
            $smStickers[] = $row;
        }
    }
}
$categories = $smCategories;
$stickers = $smStickers;
$dbCatCount = 0;
$dbStickerCount = 0;
$c1 = $conn->query('SELECT COUNT(*) AS c FROM sticker_categories WHERE is_active = 1');
if ($c1) {
    $dbCatCount = (int) $c1->fetch_assoc()['c'];
}
$c2 = $conn->query('SELECT COUNT(*) AS c FROM stickers WHERE is_active = 1');
if ($c2) {
    $dbStickerCount = (int) $c2->fetch_assoc()['c'];
}
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="mb-1">Sticker Management</h1>
        <p class="text-muted mb-0">Add sticker categories with name and file, then upload stickers under those categories. Category images will be used on the app sticker sheet.</p>
    </div>
    <div class="d-flex gap-2">
        <div class="badge badge-primary p-2"><?php echo number_format(count($categories)); ?> categories</div>
        <div class="badge badge-dark p-2"><?php echo number_format(count($stickers)); ?> stickers</div>
    </div>
</div>

<?php if ($dbCatCount > 0 || $dbStickerCount > 0) { ?>
    <div class="alert alert-success py-2">
        DB loaded: <strong><?php echo (int) $dbCatCount; ?></strong> categories,
        <strong><?php echo (int) $dbStickerCount; ?></strong> stickers
        (showing <?php echo count($categories); ?> / <?php echo count($stickers); ?>)
    </div>
<?php } elseif ($message === '') { ?>
    <div class="alert alert-warning py-2">No sticker rows found in database for this app.</div>
<?php } ?>

<?php if ($message !== '') { ?>
    <div class="alert alert-<?php echo htmlspecialchars($messageType, ENT_QUOTES, 'UTF-8'); ?>">
        <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
    </div>
<?php } ?>

<div class="row">
    <div class="col-lg-4 mb-4">
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><?php echo $editingCategory ? 'Edit Category' : 'Add Category'; ?></h5>
            </div>
            <div class="card-body">
                <form method="post" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="save_category">
                    <input type="hidden" name="category_id" value="<?php echo (int) ($editingCategory['id'] ?? 0); ?>">

                    <div class="form-group">
                        <label for="category_name"><strong>Category Name</strong></label>
                        <input
                            type="text"
                            class="form-control"
                            id="category_name"
                            name="category_name"
                            placeholder="Enter category name"
                            value="<?php echo htmlspecialchars((string) ($editingCategory['category_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                            required>
                    </div>

                    <div class="form-group">
                        <label for="category_file"><strong>Category File</strong></label>
                        <input
                            type="file"
                            class="form-control-file"
                            id="category_file"
                            name="category_file"
                            <?php echo $editingCategory ? '' : 'required'; ?>>
                        <small class="form-text text-muted">
                            Use the category image/file shown first in the app. Any file type is allowed.
                        </small>
                    </div>

                    <?php if ($editingCategory) { ?>
                        <div class="mb-3">
                            <?php echo sm_preview_html($editingCategory, 'category_name'); ?>
                        </div>
                    <?php } ?>

                    <button type="submit" class="btn btn-primary btn-block">
                        <?php echo $editingCategory ? 'Update Category' : 'Add Category'; ?>
                    </button>

                    <?php if ($editingCategory) { ?>
                        <a href="sticker_management.php" class="btn btn-light btn-block mt-2">Cancel Edit</a>
                    <?php } ?>
                </form>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header bg-dark text-white">
                <h5 class="mb-0"><?php echo $editingSticker ? 'Edit Sticker' : 'Upload Sticker'; ?></h5>
            </div>
            <div class="card-body">
                <form method="post" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="save_sticker">
                    <input type="hidden" name="sticker_id" value="<?php echo (int) ($editingSticker['id'] ?? 0); ?>">

                    <div class="form-group">
                        <label for="category_id"><strong>Choose Category</strong></label>
                        <select class="form-control" id="category_id" name="category_id" required>
                            <option value="">Select category</option>
                            <?php foreach ($categories as $category) { ?>
                                <option
                                    value="<?php echo (int) ($category['id'] ?? 0); ?>"
                                    <?php echo ((int) ($editingSticker['category_id'] ?? 0) === (int) ($category['id'] ?? 0)) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars((string) ($category['category_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php } ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="sticker_name"><strong>Sticker Name</strong></label>
                        <input
                            type="text"
                            class="form-control"
                            id="sticker_name"
                            name="sticker_name"
                            placeholder="Enter sticker name"
                            value="<?php echo htmlspecialchars((string) ($editingSticker['sticker_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                            required>
                    </div>

                    <div class="form-group">
                        <label for="sticker_file"><strong>Sticker File</strong></label>
                        <input
                            type="file"
                            class="form-control-file"
                            id="sticker_file"
                            name="sticker_file"
                            <?php echo $editingSticker ? '' : 'required'; ?>>
                        <small class="form-text text-muted">GIF, PNG, JPG, WEBP, MP4, SVGA and other file types are allowed.</small>
                    </div>

                    <?php if ($editingSticker) { ?>
                        <div class="mb-3">
                            <?php echo sm_preview_html($editingSticker); ?>
                        </div>
                    <?php } ?>

                    <button type="submit" class="btn btn-dark btn-block" <?php echo empty($categories) ? 'disabled' : ''; ?>>
                        <?php echo $editingSticker ? 'Update Sticker' : 'Upload Sticker'; ?>
                    </button>

                    <?php if ($editingSticker) { ?>
                        <a href="sticker_management.php" class="btn btn-light btn-block mt-2">Cancel Edit</a>
                    <?php } elseif (empty($categories)) { ?>
                        <small class="form-text text-danger mt-2">Add at least one category before uploading stickers.</small>
                    <?php } ?>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8 mb-4">
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-info text-white">
                <h5 class="mb-0">Categories</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-striped table-bordered align-middle mb-0">
                        <thead class="thead-dark">
                            <tr>
                                <th style="width: 70px;">#</th>
                                <th style="width: 140px;">Preview</th>
                                <th>Name</th>
                                <th style="width: 110px;">Stickers</th>
                                <th style="width: 160px;">Created</th>
                                <th style="width: 170px;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($categories)) { ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">No categories added yet.</td>
                                </tr>
                            <?php } else { ?>
                                <?php foreach ($categories as $index => $category) { ?>
                                    <tr>
                                        <td><?php echo (int) ($index + 1); ?></td>
                                        <td><?php echo sm_preview_html($category, 'category_name'); ?></td>
                                        <td>
                                            <div class="font-weight-bold"><?php echo htmlspecialchars((string) ($category['category_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                                            <div class="text-muted small"><?php echo htmlspecialchars((string) ($category['original_filename'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                                        </td>
                                        <td><?php echo number_format((int) ($category['sticker_count'] ?? 0)); ?></td>
                                        <td>
                                            <div><?php echo htmlspecialchars((string) ($category['uploaded_by_name'] ?? 'Admin'), ENT_QUOTES, 'UTF-8'); ?></div>
                                            <div class="text-muted small"><?php echo htmlspecialchars((string) ($category['created_at'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                                        </td>
                                        <td>
                                            <a href="sticker_management.php?edit_category=<?php echo (int) ($category['id'] ?? 0); ?>" class="btn btn-sm btn-primary mb-1">Edit</a>
                                            <form method="post" onsubmit="return confirm('Delete this category?');" style="display:inline-block;">
                                                <input type="hidden" name="action" value="delete_category">
                                                <input type="hidden" name="category_id" value="<?php echo (int) ($category['id'] ?? 0); ?>">
                                                <button type="submit" class="btn btn-sm btn-danger mb-1">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php } ?>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header bg-secondary text-white">
                <h5 class="mb-0">Uploaded Stickers</h5>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-striped table-bordered align-middle mb-0">
                        <thead class="thead-dark">
                            <tr>
                                <th style="width: 70px;">#</th>
                                <th style="width: 140px;">Preview</th>
                                <th>Name</th>
                                <th style="width: 170px;">Category</th>
                                <th>File Info</th>
                                <th style="width: 160px;">Uploaded</th>
                                <th style="width: 170px;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($stickers)) { ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">No stickers uploaded yet.</td>
                                </tr>
                            <?php } else { ?>
                                <?php foreach ($stickers as $index => $sticker) { ?>
                                    <tr>
                                        <td><?php echo (int) ($index + 1); ?></td>
                                        <td><?php echo sm_preview_html($sticker); ?></td>
                                        <td>
                                            <div class="font-weight-bold"><?php echo htmlspecialchars((string) ($sticker['sticker_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                                            <div class="text-muted small"><?php echo htmlspecialchars((string) ($sticker['original_filename'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                                        </td>
                                        <td><?php echo htmlspecialchars((string) ($sticker['category_name'] ?? 'Uncategorized'), ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td>
                                            <div><strong>MIME:</strong> <?php echo htmlspecialchars((string) ($sticker['mime_type'] ?? 'unknown'), ENT_QUOTES, 'UTF-8'); ?></div>
                                            <div><strong>Size:</strong> <?php echo htmlspecialchars(sm_format_bytes((int) ($sticker['file_size'] ?? 0)), ENT_QUOTES, 'UTF-8'); ?></div>
                                            <div><a href="<?php echo htmlspecialchars((string) ($sticker['file_path'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">Open file</a></div>
                                        </td>
                                        <td>
                                            <div><?php echo htmlspecialchars((string) ($sticker['uploaded_by_name'] ?? 'Admin'), ENT_QUOTES, 'UTF-8'); ?></div>
                                            <div class="text-muted small"><?php echo htmlspecialchars((string) ($sticker['created_at'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                                        </td>
                                        <td>
                                            <a href="sticker_management.php?edit_sticker=<?php echo (int) ($sticker['id'] ?? 0); ?>" class="btn btn-sm btn-primary mb-1">Edit</a>
                                            <form method="post" onsubmit="return confirm('Delete this sticker?');" style="display:inline-block;">
                                                <input type="hidden" name="action" value="delete_sticker">
                                                <input type="hidden" name="sticker_id" value="<?php echo (int) ($sticker['id'] ?? 0); ?>">
                                                <button type="submit" class="btn btn-sm btn-danger mb-1">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php } ?>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php foot(); ?>
