<?php
/** Shared profile album helpers (maximum four ordered cover photos). */
require_once __DIR__ . '/mobile_api_compat_helper.php';

if (!function_exists('user_album_decode')) {
    function user_album_decode($raw): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($raw)) {
            return [];
        }
        $photos = [];
        foreach ($raw as $url) {
            $url = is_string($url) ? trim($url) : '';
            if ($url !== '' && !in_array($url, $photos, true)) {
                $photos[] = $url;
            }
            if (count($photos) === 4) {
                break;
            }
        }
        return $photos;
    }
}

if (!function_exists('user_album_absolute_url')) {
    function user_album_absolute_url(string $url): string
    {
        $absolute = mobile_absolutize_url(trim($url));
        return str_starts_with(strtolower($absolute), 'http://')
            ? 'https://' . substr($absolute, 7)
            : $absolute;
    }
}

if (!function_exists('user_album_public_photos')) {
    function user_album_public_photos($raw): array
    {
        $photos = [];
        foreach (user_album_decode($raw) as $url) {
            $absolute = user_album_absolute_url($url);
            if ($absolute !== '' && !in_array($absolute, $photos, true)) {
                $photos[] = $absolute;
            }
        }
        return $photos;
    }
}

if (!function_exists('user_album_attach_to_user')) {
    function user_album_attach_to_user(mysqli $conn, array &$user, bool $forceFetch = false): void
    {
        $raw = $user['album_photos'] ?? null;
        if ($forceFetch || !array_key_exists('album_photos', $user)) {
            $userId = (int) ($user['id'] ?? 0);
            if ($userId > 0) {
                $stmt = $conn->prepare('SELECT album_photos FROM users WHERE id = ? LIMIT 1');
                if ($stmt) {
                    $stmt->bind_param('i', $userId);
                    if ($stmt->execute()) {
                        $row = $stmt->get_result()->fetch_assoc();
                        $raw = $row['album_photos'] ?? null;
                    }
                    $stmt->close();
                }
            }
        }
        $user['album_photos'] = user_album_public_photos($raw);
    }
}

if (!function_exists('user_album_request_present')) {
    function user_album_request_present(): bool
    {
        if (array_key_exists('album_count', $_POST) || array_key_exists('album_keep_urls', $_POST)) {
            return true;
        }
        for ($i = 0; $i < 4; $i++) {
            if (array_key_exists('album_photo_' . $i, $_POST) || isset($_FILES['album_image_' . $i])) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('user_album_is_valid_kept_url')) {
    function user_album_is_valid_kept_url(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https';
    }
}

if (!function_exists('user_album_cleanup_new_files')) {
    function user_album_cleanup_new_files(array $files): void
    {
        foreach ($files as $file) {
            if (is_string($file) && is_file($file)) {
                @unlink($file);
            }
        }
    }
}

if (!function_exists('user_album_build_from_request')) {
    /** @return array{ok:bool,photos:array,new_files:array,message?:string} */
    function user_album_build_from_request(int $userId, $currentRaw): array
    {
        if (array_key_exists('album_count', $_POST) && !preg_match('/^[0-4]$/', trim((string) $_POST['album_count']))) {
            return ['ok' => false, 'photos' => [], 'new_files' => [], 'message' => 'album_count must be between 0 and 4'];
        }

        $keepUrls = [];
        if (array_key_exists('album_keep_urls', $_POST)) {
            $keepRaw = $_POST['album_keep_urls'];
            $decodedKeep = is_array($keepRaw) ? $keepRaw : json_decode((string) $keepRaw, true);
            if (!is_array($decodedKeep)) {
                return ['ok' => false, 'photos' => [], 'new_files' => [], 'message' => 'album_keep_urls must be a JSON array'];
            }
            foreach ($decodedKeep as $url) {
                $url = is_string($url) ? trim($url) : '';
                if ($url !== '' && user_album_is_valid_kept_url($url)) {
                    $keepUrls[] = $url;
                }
            }
        }

        $current = user_album_decode($currentRaw);
        $photos = [];
        $newFiles = [];
        $absoluteDir = __DIR__ . '/uploads/album/' . $userId;
        $relativeDir = 'uploads/album/' . $userId;
        $allowedMimes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];

        for ($i = 0; $i < 4; $i++) {
            $fileKey = 'album_image_' . $i;
            $photoKey = 'album_photo_' . $i;
            $file = $_FILES[$fileKey] ?? null;
            $fileError = is_array($file) ? (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
            $slotValue = '';

            if ($fileError !== UPLOAD_ERR_NO_FILE) {
                if ($fileError !== UPLOAD_ERR_OK) {
                    user_album_cleanup_new_files($newFiles);
                    return ['ok' => false, 'photos' => [], 'new_files' => [], 'message' => "Failed to upload album slot {$i}"];
                }
                $tmp = (string) ($file['tmp_name'] ?? '');
                $size = (int) ($file['size'] ?? 0);
                if ($tmp === '' || $size <= 0 || $size > 5 * 1024 * 1024) {
                    user_album_cleanup_new_files($newFiles);
                    return ['ok' => false, 'photos' => [], 'new_files' => [], 'message' => "Album slot {$i} must be an image up to 5MB"];
                }
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = strtolower((string) $finfo->file($tmp));
                if (!isset($allowedMimes[$mime])) {
                    user_album_cleanup_new_files($newFiles);
                    return ['ok' => false, 'photos' => [], 'new_files' => [], 'message' => "Invalid image type for album slot {$i}"];
                }
                if (!is_dir($absoluteDir) && !mkdir($absoluteDir, 0755, true) && !is_dir($absoluteDir)) {
                    user_album_cleanup_new_files($newFiles);
                    return ['ok' => false, 'photos' => [], 'new_files' => [], 'message' => 'Failed to create album upload directory'];
                }
                $filename = sprintf('album_%d_%s.%s', $i, bin2hex(random_bytes(8)), $allowedMimes[$mime]);
                $absolutePath = $absoluteDir . '/' . $filename;
                if (!move_uploaded_file($tmp, $absolutePath)) {
                    user_album_cleanup_new_files($newFiles);
                    return ['ok' => false, 'photos' => [], 'new_files' => [], 'message' => "Failed to save album slot {$i}"];
                }
                $newFiles[] = $absolutePath;
                $slotValue = $relativeDir . '/' . $filename;
            } elseif (array_key_exists($photoKey, $_POST)) {
                $candidate = trim((string) $_POST[$photoKey]);
                if ($candidate !== '' && user_album_is_valid_kept_url($candidate)) {
                    $slotValue = $candidate;
                }
            } elseif (isset($current[$i]) && in_array(user_album_absolute_url($current[$i]), $keepUrls, true)) {
                $slotValue = $current[$i];
            }

            if ($slotValue !== '' && !in_array($slotValue, $photos, true)) {
                $photos[] = $slotValue;
            }
        }

        return ['ok' => true, 'photos' => array_slice($photos, 0, 4), 'new_files' => $newFiles];
    }
}

if (!function_exists('user_album_delete_removed_local_files')) {
    function user_album_delete_removed_local_files(int $userId, $oldRaw, $newRaw): void
    {
        $keptAbsolute = user_album_public_photos($newRaw);
        $userDir = realpath(__DIR__ . '/uploads/album/' . $userId);
        if ($userDir === false) {
            return;
        }
        foreach (user_album_decode($oldRaw) as $old) {
            if (in_array(user_album_absolute_url($old), $keptAbsolute, true) || preg_match('~^https?://~i', $old)) {
                continue;
            }
            $candidate = realpath(__DIR__ . '/' . ltrim($old, '/'));
            if ($candidate !== false && str_starts_with($candidate, $userDir . DIRECTORY_SEPARATOR) && is_file($candidate)) {
                @unlink($candidate);
            }
        }
    }
}
