<?php
/**
 * Sticker database seeder for Swan Star.
 * Populates categories (Love, Funny, General) and nests animated stickers under each category.
 */
declare(strict_types=1);

if (!defined('SKIP_SESSION')) {
    define('SKIP_SESSION', true);
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/sticker_schema.php';
require_once __DIR__ . '/api_cache_helper.php';

function seed_stickers(mysqli $conn): array
{
    ensure_sticker_schema($conn);

    $publicRoot = realpath(__DIR__) ?: __DIR__;
    $tigerEmojiDir = $publicRoot . '/uploads/stickers/tiger/emoji';
    $zipPath = $publicRoot . '/uploads/stickers/sticker_1792078433_ac50063f.zip';

    // If tiger/emoji folder doesn't exist yet, extract from existing zip if available
    if (!is_dir($tigerEmojiDir) && is_file($zipPath) && class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) === true) {
            @mkdir($publicRoot . '/uploads/stickers/tiger', 0755, true);
            $zip->extractTo($publicRoot . '/uploads/stickers/tiger');
            $zip->close();
        }
    }

    // 1. Ensure Love, Funny, and General categories exist and are active
    $loveCatId = 0;
    $funnyCatId = 0;
    $generalCatId = 0;

    $catRes = $conn->query("SELECT id, category_name FROM sticker_categories WHERE is_active = 1 ORDER BY id ASC");
    if ($catRes) {
        while ($row = $catRes->fetch_assoc()) {
            $name = strtolower(trim((string) $row['category_name']));
            if ($name === 'love' && $loveCatId === 0) {
                $loveCatId = (int) $row['id'];
            } elseif ($name === 'funny' && $funnyCatId === 0) {
                $funnyCatId = (int) $row['id'];
            } elseif ($name === 'general' && $generalCatId === 0) {
                $generalCatId = (int) $row['id'];
            }
        }
    }

    if ($loveCatId === 0) {
        $checkAny = $conn->query("SELECT id FROM sticker_categories WHERE category_name = 'Love' LIMIT 1");
        if ($checkAny && $row = $checkAny->fetch_assoc()) {
            $loveCatId = (int) $row['id'];
            $conn->query("UPDATE sticker_categories SET is_active = 1 WHERE id = $loveCatId");
        } else {
            $conn->query("INSERT INTO sticker_categories (category_name, name, file_path, original_filename, mime_type, file_extension, is_active)
                          VALUES ('Love', 'Love', '/uploads/stickers/sticker_category_1792016357_4b93c29c.gif', 'love_category.gif', 'image/gif', 'gif', 1)");
            $loveCatId = (int) $conn->insert_id;
        }
    }

    if ($funnyCatId === 0) {
        $checkAny = $conn->query("SELECT id FROM sticker_categories WHERE category_name = 'Funny' LIMIT 1");
        if ($checkAny && $row = $checkAny->fetch_assoc()) {
            $funnyCatId = (int) $row['id'];
            $conn->query("UPDATE sticker_categories SET is_active = 1 WHERE id = $funnyCatId");
        } else {
            $conn->query("INSERT INTO sticker_categories (category_name, name, file_path, original_filename, mime_type, file_extension, is_active)
                          VALUES ('Funny', 'Funny', '/uploads/stickers/sticker_category_1792081167_c8e0ffaa.gif', 'funny_category.gif', 'image/gif', 'gif', 1)");
            $funnyCatId = (int) $conn->insert_id;
        }
    }

    if ($generalCatId === 0) {
        $checkAny = $conn->query("SELECT id FROM sticker_categories WHERE category_name = 'General' LIMIT 1");
        if ($checkAny && $row = $checkAny->fetch_assoc()) {
            $generalCatId = (int) $row['id'];
        } else {
            $conn->query("INSERT INTO sticker_categories (category_name, name, file_path, original_filename, mime_type, file_extension, file_size, is_active)
                          VALUES ('General', 'General', '/uploads/stickers/sticker_category_1785562415_a376e89a.webp', 'gif_1.webp', 'image/webp', 'webp', 237084, 1)");
            $generalCatId = (int) $conn->insert_id;
        }
    }
    $conn->query("UPDATE sticker_categories
                  SET name = 'General', file_path = '/uploads/stickers/sticker_category_1785562415_a376e89a.webp',
                      original_filename = 'gif_1.webp', mime_type = 'image/webp', file_extension = 'webp',
                      file_size = 237084, is_active = 1
                  WHERE id = $generalCatId");

    // 2. Define standard stickers
    $stickersToSeed = [
        // --- LOVE STICKERS ---
        [
            'category_id' => $loveCatId,
            'category' => 'Love',
            'name' => 'Heart Eyes',
            'file_path' => '/uploads/stickers/tiger/emoji/tiger_18.gif',
            'original_filename' => 'tiger_heart_eyes.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],
        [
            'category_id' => $loveCatId,
            'category' => 'Love',
            'name' => 'Blushing Love',
            'file_path' => '/uploads/stickers/tiger/emoji/tiger_4.gif',
            'original_filename' => 'tiger_blushing.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],
        [
            'category_id' => $loveCatId,
            'category' => 'Love',
            'name' => 'Star Love',
            'file_path' => '/uploads/stickers/tiger/emoji/tiger_11.gif',
            'original_filename' => 'tiger_star_eyes.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],
        [
            'category_id' => $loveCatId,
            'category' => 'Love',
            'name' => 'Sweet Smile',
            'file_path' => '/uploads/stickers/tiger/emoji/tiger_2.gif',
            'original_filename' => 'tiger_sweet_smile.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],
        [
            'category_id' => $loveCatId,
            'category' => 'Love',
            'name' => 'Peace & Love',
            'file_path' => '/uploads/stickers/tiger/emoji/tiger_7.gif',
            'original_filename' => 'tiger_peace_cheers.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],
        [
            'category_id' => $loveCatId,
            'category' => 'Love',
            'name' => 'Puppy Love',
            'file_path' => '/uploads/stickers/sticker_1792000093_bb02bd4f.gif',
            'original_filename' => 'puppy_eyes_pleading.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],
        [
            'category_id' => $loveCatId,
            'category' => 'Love',
            'name' => 'Kitty Dance',
            'file_path' => '/uploads/stickers/sticker_1792000447_142f21f6.gif',
            'original_filename' => 'cute_kitty_dance.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],
        [
            'category_id' => $loveCatId,
            'category' => 'Love',
            'name' => 'Love Celebration',
            'file_path' => '/uploads/stickers/tiger/emoji/tiger_19.gif',
            'original_filename' => 'tiger_glowsticks.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],

        // --- FUNNY STICKERS ---
        [
            'category_id' => $funnyCatId,
            'category' => 'Funny',
            'name' => 'LOL Excited',
            'file_path' => '/uploads/stickers/tiger/emoji/tiger_12.gif',
            'original_filename' => 'tiger_lol_excited.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],
        [
            'category_id' => $funnyCatId,
            'category' => 'Funny',
            'name' => 'Cheeky Wink',
            'file_path' => '/uploads/stickers/tiger/emoji/tiger_6.gif',
            'original_filename' => 'tiger_cheeky_wink.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],
        [
            'category_id' => $funnyCatId,
            'category' => 'Funny',
            'name' => 'Cool Shades',
            'file_path' => '/uploads/stickers/tiger/emoji/tiger_16.gif',
            'original_filename' => 'tiger_sunglasses.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],
        [
            'category_id' => $funnyCatId,
            'category' => 'Funny',
            'name' => 'Dancing Bunny',
            'file_path' => '/uploads/stickers/sticker_1792001167_891cc346.gif',
            'original_filename' => 'dancing_bunny.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],
        [
            'category_id' => $funnyCatId,
            'category' => 'Funny',
            'name' => 'Drama Crying',
            'file_path' => '/uploads/stickers/sticker_1792000204_b4fbc52c.gif',
            'original_filename' => 'drama_waterfall_crying.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],
        [
            'category_id' => $funnyCatId,
            'category' => 'Funny',
            'name' => 'Shocked Screaming',
            'file_path' => '/uploads/stickers/tiger/emoji/tiger_3.gif',
            'original_filename' => 'tiger_shocked.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],
        [
            'category_id' => $funnyCatId,
            'category' => 'Funny',
            'name' => 'Smug Wink',
            'file_path' => '/uploads/stickers/tiger/emoji/tiger_0.gif',
            'original_filename' => 'tiger_smug.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],
        [
            'category_id' => $funnyCatId,
            'category' => 'Funny',
            'name' => 'Fire Rage',
            'file_path' => '/uploads/stickers/tiger/emoji/tiger_13.gif',
            'original_filename' => 'tiger_fire_rage.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],
        [
            'category_id' => $funnyCatId,
            'category' => 'Funny',
            'name' => 'Thunder Alert',
            'file_path' => '/uploads/stickers/tiger/emoji/tiger_5.gif',
            'original_filename' => 'tiger_thunder_alert.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],
        [
            'category_id' => $funnyCatId,
            'category' => 'Funny',
            'name' => 'Big Tears',
            'file_path' => '/uploads/stickers/tiger/emoji/tiger_8.gif',
            'original_filename' => 'tiger_big_tears.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],
        [
            'category_id' => $funnyCatId,
            'category' => 'Funny',
            'name' => 'Exhausted',
            'file_path' => '/uploads/stickers/tiger/emoji/tiger_9.gif',
            'original_filename' => 'tiger_exhausted.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],
        [
            'category_id' => $funnyCatId,
            'category' => 'Funny',
            'name' => 'Thinking',
            'file_path' => '/uploads/stickers/tiger/emoji/tiger_17.gif',
            'original_filename' => 'tiger_thinking.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],
        [
            'category_id' => $funnyCatId,
            'category' => 'Funny',
            'name' => 'Suspicious',
            'file_path' => '/uploads/stickers/tiger/emoji/tiger_10.gif',
            'original_filename' => 'tiger_suspicious.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],
        [
            'category_id' => $funnyCatId,
            'category' => 'Funny',
            'name' => 'Bored Sigh',
            'file_path' => '/uploads/stickers/tiger/emoji/tiger_15.gif',
            'original_filename' => 'tiger_bored_sigh.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],
        [
            'category_id' => $funnyCatId,
            'category' => 'Funny',
            'name' => 'Puzzled What',
            'file_path' => '/uploads/stickers/tiger/emoji/tiger_1.gif',
            'original_filename' => 'tiger_puzzled.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],
        [
            'category_id' => $funnyCatId,
            'category' => 'Funny',
            'name' => 'Droopy Sad',
            'file_path' => '/uploads/stickers/tiger/emoji/tiger_14.gif',
            'original_filename' => 'tiger_droopy_sad.gif',
            'mime_type' => 'image/gif',
            'file_extension' => 'gif',
        ],
    ];

    $generalStickers = [
        ['Well come', 'sticker_1785562480_010605df.webp', 'gif_1.webp'],
        ['Kiss', 'sticker_1785562583_544cce2d.webp', 'gif_10.webp'],
        ['Kiss 2', 'sticker_1785562620_0f415401.webp', 'gif_11.webp'],
        ['Love', 'sticker_1785562670_69ae7fe6.webp', 'gif_12.webp'],
        ['Hart', 'sticker_1785562714_84c2c8f2.webp', 'gif_13.webp'],
        ['Surprised', 'sticker_1785562744_91371060.webp', 'gif_14.webp'],
        ['Style', 'sticker_1785562770_62513827.webp', 'gif_15.webp'],
        ['Kissing', 'sticker_1785562944_8e087cb2.webp', 'gif_16.webp'],
        ['Sleeping', 'sticker_1785562970_fc3a5546.webp', 'gif_17.webp'],
        ['Shawer', 'sticker_1785562998_8398fa1b.webp', 'gif_18.webp'],
        ['Harti', 'sticker_1785563030_47ba0683.webp', 'gif_19.webp'],
        ['Thank you', 'sticker_1785563059_18632f1c.webp', 'gif_2.webp'],
        ['Competition', 'sticker_1785563089_3304cb80.webp', 'gif_20.webp'],
        ['Competition 2', 'sticker_1785563127_03d6faed.webp', 'gif_21.webp'],
        ['Hair', 'sticker_1785563152_baaa0739.webp', 'gif_22.webp'],
        ['Kiss style', 'sticker_1785563176_11ebc62b.webp', 'gif_23.webp'],
        ['Smoking', 'sticker_1785563204_d609fbfd.webp', 'gif_24.webp'],
        ['Smile', 'sticker_1785563236_7767d108.webp', 'gif_25.webp'],
        ['Enocent', 'sticker_1785563258_92e5af32.webp', 'gif_26.webp'],
        ['Shameing', 'sticker_1785563292_35f6d464.webp', 'gif_27.webp'],
        ['Lovely', 'sticker_1785563360_7138a8d0.webp', 'gif_28.webp'],
        ['Crying', 'sticker_1785563488_54cca652.webp', 'gif_29.webp'],
        ['Sorry', 'sticker_1785563509_b860bcf4.webp', 'gif_3.webp'],
        ['Very sad', 'sticker_1785563535_f8504f61.webp', 'gif_30.webp'],
        ['Lovely 2', 'sticker_1785563565_24c3fff9.webp', 'gif_31.webp'],
        ['Spical', 'sticker_1785563596_ed13a52e.webp', 'gif_32.webp'],
        ['Dance', 'sticker_1785563631_e2ebbcaf.webp', 'gif_33.webp'],
        ['Anger', 'sticker_1785563666_95ebacdc.webp', 'gif_34.webp'],
        ['Smile 2', 'sticker_1785563708_7d5159ad.webp', 'gif_35.webp'],
        ['Kissing', 'sticker_1785563730_a00191a4.webp', 'gif_37.webp'],
        ['Kissing 2', 'sticker_1785563749_268c8919.webp', 'gif_36.webp'],
        ['A', 'sticker_1785563776_8aac8c83.webp', 'gif_38.webp'],
        ['Silent', 'sticker_1785563805_1ec9c463.webp', 'gif_39.webp'],
        ['Sorry 2', 'sticker_1785563835_59b954f1.webp', 'gif_4.webp'],
        ['Lipstick', 'sticker_1785563864_9a938ca7.webp', 'gif_40.webp'],
        ['B', 'sticker_1785563895_4de6a0db.webp', 'gif_41.webp'],
        ['C', 'sticker_1785563913_c52bcf00.webp', 'gif_42.webp'],
        ['D', 'sticker_1785563937_924cb580.webp', 'gif_43.webp'],
        ['Teeth cleaning', 'sticker_1785563968_9e817157.webp', 'gif_44.webp'],
        ['E', 'sticker_1785564005_2ea92318.webp', 'gif_45.webp'],
        ['Music', 'sticker_1785564028_efe9d9d9.webp', 'gif_46.webp'],
        ['Smile 4', 'sticker_1785564059_cfb179a2.webp', 'gif_47.webp'],
        ['F', 'sticker_1785564085_05b5cdb9.webp', 'gif_48.webp'],
        ['G', 'sticker_1785564107_2df112db.webp', 'gif_49.webp'],
        ['H', 'sticker_1785564131_ebc0a187.webp', 'gif_5.webp'],
        ['I', 'sticker_1785564154_b3487c88.webp', 'gif_50.webp'],
        ['Sad', 'sticker_1785564193_247d8c3a.webp', 'gif_51.webp'],
        ['Fiver', 'sticker_1785564229_fea449bf.webp', 'gif_52.webp'],
        ['Hello', 'sticker_1785564327_05e04e89.webp', 'gif_53.webp'],
        ['J', 'sticker_1785564360_df77a802.webp', 'gif_54.webp'],
        ['K', 'sticker_1785564391_c22002b2.webp', 'gif_55.webp'],
        ['K', 'sticker_1785564430_2b24b4c3.webp', 'gif_56.webp'],
        ['L', 'sticker_1785564454_d5386ead.webp', 'gif_6.webp'],
        ['L', 'sticker_1785564455_dfd639f1.webp', 'gif_6.webp'],
        ['M', 'sticker_1785564475_a5b631e8.webp', 'gif_7.webp'],
        ['N', 'sticker_1785564499_22aa6f52.webp', 'gif_8.webp'],
        ['P', 'sticker_1785564516_1021d725.webp', 'gif_9.webp'],
    ];
    foreach ($generalStickers as [$name, $storedFilename, $originalFilename]) {
        $stickersToSeed[] = [
            'category_id' => $generalCatId,
            'category' => 'General',
            'name' => $name,
            'file_path' => '/uploads/stickers/' . $storedFilename,
            'original_filename' => $originalFilename,
            'mime_type' => 'image/webp',
            'file_extension' => 'webp',
        ];
    }

    $hasCategoryCol = sticker_schema_column_exists($conn, 'stickers', 'category');
    $hasFileTypeCol = sticker_schema_column_exists($conn, 'stickers', 'file_type');
    $hasNameCol = sticker_schema_column_exists($conn, 'stickers', 'name');
    $hasImageUrlCol = sticker_schema_column_exists($conn, 'stickers', 'image_url');

    $inserted = 0;
    $updated = 0;

    foreach ($stickersToSeed as $stk) {
        $catId = (int) $stk['category_id'];
        $name = (string) $stk['name'];
        $filePath = (string) $stk['file_path'];
        $origName = (string) $stk['original_filename'];
        $mime = (string) $stk['mime_type'];
        $ext = (string) $stk['file_extension'];
        $absFile = $publicRoot . $filePath;
        $fileSize = is_file($absFile) ? (int) filesize($absFile) : 0;
        $legacyCategory = (string) ($stk['category'] ?? '');

        // File paths are stable and preserve stickers that intentionally share a display name.
        $checkStmt = $conn->prepare("SELECT id FROM stickers WHERE category_id = ? AND file_path = ? LIMIT 1");
        $checkStmt->bind_param('is', $catId, $filePath);
        $checkStmt->execute();
        $res = $checkStmt->get_result();
        $existing = $res ? $res->fetch_assoc() : null;
        $checkStmt->close();

        if ($existing) {
            $stkId = (int) $existing['id'];
            $upSql = "UPDATE stickers SET file_path = ?, original_filename = ?, mime_type = ?, file_extension = ?, file_size = ?, is_active = 1";
            if ($hasNameCol) $upSql .= ", name = " . "'" . $conn->real_escape_string($name) . "'";
            if ($hasImageUrlCol) $upSql .= ", image_url = " . "'" . $conn->real_escape_string($filePath) . "'";
            if ($hasCategoryCol) $upSql .= ", category = " . "'" . $conn->real_escape_string($legacyCategory) . "'";
            if ($hasFileTypeCol) $upSql .= ", file_type = " . "'" . $conn->real_escape_string($ext) . "'";
            $upSql .= " WHERE id = $stkId";

            $stmt = $conn->prepare($upSql);
            $stmt->bind_param('ssssi', $filePath, $origName, $mime, $ext, $fileSize);
            $stmt->execute();
            $stmt->close();
            $updated++;
        } else {
            $cols = ['category_id', 'sticker_name', 'file_path', 'original_filename', 'mime_type', 'file_extension', 'file_size', 'is_active'];
            $placeholders = ['?', '?', '?', '?', '?', '?', '?', '1'];
            $types = 'isssssi';
            $params = [$catId, $name, $filePath, $origName, $mime, $ext, $fileSize];

            if ($hasNameCol) {
                $cols[] = 'name';
                $placeholders[] = '?';
                $types .= 's';
                $params[] = $name;
            }
            if ($hasImageUrlCol) {
                $cols[] = 'image_url';
                $placeholders[] = '?';
                $types .= 's';
                $params[] = $filePath;
            }
            if ($hasCategoryCol) {
                $cols[] = 'category';
                $placeholders[] = '?';
                $types .= 's';
                $params[] = $legacyCategory;
            }
            if ($hasFileTypeCol) {
                $cols[] = 'file_type';
                $placeholders[] = '?';
                $types .= 's';
                $params[] = $ext;
            }

            $insSql = "INSERT INTO stickers (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $placeholders) . ")";
            $stmt = $conn->prepare($insSql);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $stmt->close();
            $inserted++;
        }
    }

    if (function_exists('api_cache_stickers_bust')) {
        api_cache_stickers_bust();
    }

    return [
        'status' => 'success',
        'message' => 'Stickers seeded successfully',
        'love_category_id' => $loveCatId,
        'funny_category_id' => $funnyCatId,
        'general_category_id' => $generalCatId,
        'inserted' => $inserted,
        'updated' => $updated,
        'total' => count($stickersToSeed),
    ];
}

if (PHP_SAPI === 'cli' || (!empty($_GET['run']) && $_GET['run'] === '1')) {
    $result = seed_stickers($conn);
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
}
