<?php

function sticker_schema_column_exists(mysqli $conn, string $table, string $column): bool
{
    $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $safeColumn = $conn->real_escape_string($column);
    $result = $conn->query("SHOW COLUMNS FROM `$safeTable` LIKE '$safeColumn'");
    return $result && $result->num_rows > 0;
}

function setup_sticker_database_tables($conn) {
    ensure_sticker_schema($conn);
}

function sticker_schema_table_exists(mysqli $conn, string $table): bool
{
    $safeTable = $conn->real_escape_string($table);
    $result = $conn->query("SHOW TABLES LIKE '$safeTable'");
    return $result && $result->num_rows > 0;
}

function ensure_sticker_schema(mysqli $conn): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }

    $apcuKey = 'sticker_schema_ready_v1';
    if (function_exists('apcu_fetch') && apcu_fetch($apcuKey)) {
        $ensured = true;
        return;
    }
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

    $categoryColumns = [
        'category_name' => "ALTER TABLE sticker_categories ADD COLUMN category_name VARCHAR(255) NOT NULL DEFAULT '' AFTER id",
        'file_path' => 'ALTER TABLE sticker_categories ADD COLUMN file_path TEXT NULL AFTER category_name',
        'original_filename' => 'ALTER TABLE sticker_categories ADD COLUMN original_filename VARCHAR(255) DEFAULT NULL AFTER file_path',
        'mime_type' => 'ALTER TABLE sticker_categories ADD COLUMN mime_type VARCHAR(191) DEFAULT NULL AFTER original_filename',
        'file_extension' => 'ALTER TABLE sticker_categories ADD COLUMN file_extension VARCHAR(40) DEFAULT NULL AFTER mime_type',
        'file_size' => 'ALTER TABLE sticker_categories ADD COLUMN file_size BIGINT NOT NULL DEFAULT 0 AFTER file_extension',
        'uploaded_by' => 'ALTER TABLE sticker_categories ADD COLUMN uploaded_by INT DEFAULT NULL AFTER file_size',
        'updated_at' => 'ALTER TABLE sticker_categories ADD COLUMN updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
    ];
    foreach ($categoryColumns as $column => $sql) {
        if (!sticker_schema_column_exists($conn, 'sticker_categories', $column)) {
            $conn->query($sql);
        }
    }
    if (sticker_schema_column_exists($conn, 'sticker_categories', 'name')) {
        $conn->query("UPDATE sticker_categories SET category_name = name WHERE (category_name IS NULL OR category_name = '') AND name IS NOT NULL");
    }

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

    $columns = [
        'category_id' => "ALTER TABLE stickers ADD COLUMN category_id INT NOT NULL DEFAULT 0 AFTER id",
        'sticker_name' => "ALTER TABLE stickers ADD COLUMN sticker_name VARCHAR(255) NOT NULL DEFAULT '' AFTER category_id",
        'file_path' => "ALTER TABLE stickers ADD COLUMN file_path TEXT NULL AFTER sticker_name",
        'original_filename' => "ALTER TABLE stickers ADD COLUMN original_filename VARCHAR(255) DEFAULT NULL AFTER file_path",
        'mime_type' => "ALTER TABLE stickers ADD COLUMN mime_type VARCHAR(191) DEFAULT NULL AFTER original_filename",
        'file_extension' => "ALTER TABLE stickers ADD COLUMN file_extension VARCHAR(40) DEFAULT NULL AFTER mime_type",
        'file_size' => "ALTER TABLE stickers ADD COLUMN file_size BIGINT DEFAULT 0 AFTER file_extension",
        'uploaded_by' => "ALTER TABLE stickers ADD COLUMN uploaded_by INT DEFAULT NULL AFTER file_size",
        'file_type' => "ALTER TABLE stickers ADD COLUMN file_type VARCHAR(40) NULL DEFAULT '' AFTER file_extension",
        'category' => "ALTER TABLE stickers ADD COLUMN category VARCHAR(100) NULL DEFAULT '' AFTER uploaded_by",
        'is_active' => "ALTER TABLE stickers ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1",
        'created_at' => "ALTER TABLE stickers ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP",
        'updated_at' => "ALTER TABLE stickers ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP",
    ];

    foreach ($columns as $column => $sql) {
        if (!sticker_schema_column_exists($conn, 'stickers', $column)) {
            $conn->query($sql);
        }
    }

    if (sticker_schema_column_exists($conn, 'stickers', 'name')) {
        $conn->query("ALTER TABLE stickers MODIFY COLUMN name VARCHAR(120) NOT NULL DEFAULT ''");
        $conn->query("UPDATE stickers SET sticker_name = name WHERE (sticker_name IS NULL OR sticker_name = '') AND name IS NOT NULL AND name <> ''");
    }

    if (sticker_schema_column_exists($conn, 'stickers', 'name')) {
        @$conn->query("ALTER TABLE stickers MODIFY COLUMN name VARCHAR(120) NOT NULL DEFAULT ''");
    }
    if (sticker_schema_column_exists($conn, 'stickers', 'image_url')) {
        @$conn->query("ALTER TABLE stickers MODIFY COLUMN image_url TEXT NULL");
        $conn->query("UPDATE stickers SET file_path = image_url WHERE (file_path IS NULL OR file_path = '') AND image_url IS NOT NULL AND image_url <> ''");
    }

    if (sticker_schema_column_exists($conn, 'stickers', 'file_type')) {
        $conn->query("UPDATE stickers SET file_extension = file_type WHERE (file_extension IS NULL OR file_extension = '') AND file_type IS NOT NULL AND file_type <> ''");
    }

    $hasOldCategory = sticker_schema_column_exists($conn, 'stickers', 'category');
    if ($hasOldCategory) {
        $conn->query("
            INSERT INTO sticker_categories (category_name, file_path, original_filename, is_active)
            SELECT DISTINCT s.category, '', '', 1
            FROM stickers s
            LEFT JOIN sticker_categories c
                ON c.category_name = CONVERT(s.category USING utf8mb4) COLLATE utf8mb4_unicode_ci
            WHERE s.category IS NOT NULL
              AND s.category <> ''
              AND c.id IS NULL
        ");

        $conn->query("
            UPDATE stickers s
            INNER JOIN sticker_categories c
                ON c.category_name = CONVERT(s.category USING utf8mb4) COLLATE utf8mb4_unicode_ci
            SET s.category_id = c.id
            WHERE s.category_id = 0
        ");
    }

    if (function_exists('apcu_store')) {
        @apcu_store($apcuKey, 1, 86400);
    }
    $ensured = true;
}
