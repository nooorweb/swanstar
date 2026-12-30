<?php
/**
 * Home All-list top 1/2/3 room card frames.
 * Public read: get_top_room_frames.php. Admin writes stay in the panel.
 */

if (!function_exists('top_room_frames_public_base')) {
    function top_room_frames_public_base(): string
    {
        return 'https://swanstarvoice.online';
    }
}

if (!function_exists('top_room_frames_upload_dir')) {
    function top_room_frames_upload_dir(): string
    {
        $dir = __DIR__ . '/uploads/top_room_frames';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        return $dir;
    }
}

if (!function_exists('top_room_frames_ensure_schema')) {
    function top_room_frames_ensure_schema(mysqli $conn): bool
    {
        try {
            $ok = $conn->query(
                "CREATE TABLE IF NOT EXISTS top_room_frames (
                    `rank` TINYINT UNSIGNED NOT NULL,
                    frame_url VARCHAR(512) NULL,
                    updated_at DATETIME NULL,
                    updated_by VARCHAR(100) NULL,
                    PRIMARY KEY (`rank`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
            if (!$ok) {
                return false;
            }
            return (bool) $conn->query(
                "INSERT IGNORE INTO top_room_frames (`rank`, frame_url, updated_at, updated_by)
                 VALUES (1, NULL, NULL, NULL), (2, NULL, NULL, NULL), (3, NULL, NULL, NULL)"
            );
        } catch (Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('top_room_frames_abs_url')) {
    function top_room_frames_abs_url(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        if (preg_match('#^https://#i', $url)) {
            return $url;
        }
        if (preg_match('#^http://#i', $url)) {
            return 'https://' . substr($url, 7);
        }
        return rtrim(top_room_frames_public_base(), '/') . '/' . ltrim($url, '/');
    }
}

if (!function_exists('top_room_frames_fetch_rows')) {
    /** @return list<array<string,mixed>>|null */
    function top_room_frames_fetch_rows(mysqli $conn): ?array
    {
        if (!top_room_frames_ensure_schema($conn)) {
            return null;
        }
        try {
            $res = $conn->query('SELECT `rank`, frame_url, updated_at, updated_by FROM top_room_frames WHERE `rank` IN (1,2,3) ORDER BY `rank` ASC');
        } catch (Throwable $e) {
            return null;
        }
        if (!$res) {
            return null;
        }
        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
        return $rows;
    }
}

if (!function_exists('top_room_frames_build_payload')) {
    /**
     * @param list<array<string,mixed>> $rows
     * @return array{status:string,data:array{frames:list<array{rank:int,frame_url:?string}>}}
     */
    function top_room_frames_build_payload(array $rows): array
    {
        $byRank = [1 => null, 2 => null, 3 => null];
        foreach ($rows as $row) {
            $rank = (int) ($row['rank'] ?? 0);
            if ($rank < 1 || $rank > 3) {
                continue;
            }
            $byRank[$rank] = top_room_frames_abs_url(isset($row['frame_url']) ? (string) $row['frame_url'] : null);
        }
        $any = false;
        foreach ($byRank as $url) {
            if ($url !== null) {
                $any = true;
                break;
            }
        }
        $frames = [];
        if ($any) {
            foreach ($byRank as $rank => $url) {
                $frames[] = ['rank' => $rank, 'frame_url' => $url];
            }
        }
        return [
            'status' => 'success',
            'data' => ['frames' => $frames],
        ];
    }
}

if (!function_exists('top_room_frames_pb_varint')) {
    function top_room_frames_pb_varint(string $buf, int &$i): ?int
    {
        $len = strlen($buf);
        $shift = 0;
        $val = 0;
        while ($i < $len) {
            $b = ord($buf[$i++]);
            $val |= ($b & 0x7f) << $shift;
            if (($b & 0x80) === 0) {
                return $val;
            }
            $shift += 7;
            if ($shift > 63) {
                return null;
            }
        }
        return null;
    }
}

if (!function_exists('top_room_frames_pb_skip')) {
    function top_room_frames_pb_skip(string $buf, int &$i, int $wire): bool
    {
        $len = strlen($buf);
        if ($wire === 0) {
            return top_room_frames_pb_varint($buf, $i) !== null;
        }
        if ($wire === 1) {
            $i += 8;
            return $i <= $len;
        }
        if ($wire === 5) {
            $i += 4;
            return $i <= $len;
        }
        if ($wire === 2) {
            $n = top_room_frames_pb_varint($buf, $i);
            if ($n === null) {
                return false;
            }
            $i += $n;
            return $i <= $len;
        }
        return false;
    }
}

if (!function_exists('top_room_frames_parse_svga2')) {
    /**
     * @return array{ok:bool,message?:string,width?:int,height?:int,fps?:int,frames?:int,has_audio?:bool}
     */
    function top_room_frames_parse_svga2(string $bytes): array
    {
        $trim = ltrim($bytes);
        if ($trim !== '' && ($trim[0] === '{' || $trim[0] === '[')) {
            return ['ok' => false, 'message' => 'SVGA 1.x JSON is not supported. Upload SVGA 2.x.'];
        }
        $raw = @gzuncompress($bytes);
        if ($raw === false) {
            $raw = @gzdecode($bytes);
        }
        if ($raw === false) {
            $raw = @gzinflate($bytes);
        }
        if ($raw === false || $raw === '') {
            return ['ok' => false, 'message' => 'Could not read SVGA 2.x data. File may be corrupt or SVGA 1.x.'];
        }

        $i = 0;
        $len = strlen($raw);
        $version = '';
        $params = '';
        $hasAudio = false;
        while ($i < $len) {
            $key = top_room_frames_pb_varint($raw, $i);
            if ($key === null) {
                break;
            }
            $field = $key >> 3;
            $wire = $key & 7;
            if ($field === 1 && $wire === 2) {
                $n = top_room_frames_pb_varint($raw, $i);
                if ($n === null || $i + $n > $len) {
                    return ['ok' => false, 'message' => 'SVGA movie version is unreadable.'];
                }
                $version = substr($raw, $i, $n);
                $i += $n;
                continue;
            }
            if ($field === 2 && $wire === 2) {
                $n = top_room_frames_pb_varint($raw, $i);
                if ($n === null || $i + $n > $len) {
                    return ['ok' => false, 'message' => 'SVGA movie size is unreadable.'];
                }
                $params = substr($raw, $i, $n);
                $i += $n;
                continue;
            }
            if ($field === 5 && $wire === 2) {
                $n = top_room_frames_pb_varint($raw, $i);
                if ($n === null || $i + $n > $len) {
                    return ['ok' => false, 'message' => 'SVGA audio block is unreadable.'];
                }
                if ($n > 0) {
                    $hasAudio = true;
                }
                $i += $n;
                continue;
            }
            if (!top_room_frames_pb_skip($raw, $i, $wire)) {
                break;
            }
        }

        if ($version !== '' && $version[0] !== '2') {
            return ['ok' => false, 'message' => 'Only SVGA 2.x is supported (found version ' . $version . ').'];
        }
        if ($hasAudio) {
            return ['ok' => false, 'message' => 'SVGA audio is not supported. Export the animation without sound.'];
        }
        if ($params === '') {
            return ['ok' => false, 'message' => 'SVGA 2.x is missing width/height.'];
        }

        $pi = 0;
        $plen = strlen($params);
        $width = 0.0;
        $height = 0.0;
        $fps = 0;
        $frames = 0;
        while ($pi < $plen) {
            $key = top_room_frames_pb_varint($params, $pi);
            if ($key === null) {
                break;
            }
            $field = $key >> 3;
            $wire = $key & 7;
            if (($field === 1 || $field === 2) && $wire === 5 && $pi + 4 <= $plen) {
                $f = unpack('g', substr($params, $pi, 4));
                $pi += 4;
                $num = (float) ($f[1] ?? 0);
                if ($field === 1) {
                    $width = $num;
                } else {
                    $height = $num;
                }
                continue;
            }
            if (($field === 3 || $field === 4) && $wire === 0) {
                $v = top_room_frames_pb_varint($params, $pi);
                if ($v === null) {
                    break;
                }
                if ($field === 3) {
                    $fps = $v;
                } else {
                    $frames = $v;
                }
                continue;
            }
            if (!top_room_frames_pb_skip($params, $pi, $wire)) {
                break;
            }
        }

        $w = (int) round($width);
        $h = (int) round($height);
        if ($w < 1 || $h < 1) {
            return ['ok' => false, 'message' => 'SVGA 2.x width/height could not be read.'];
        }
        return [
            'ok' => true,
            'width' => $w,
            'height' => $h,
            'fps' => $fps,
            'frames' => $frames,
            'has_audio' => false,
        ];
    }
}

if (!function_exists('top_room_frames_png_has_alpha')) {
    function top_room_frames_png_has_alpha(string $bytes): bool
    {
        if (strlen($bytes) < 26 || substr($bytes, 0, 8) !== "\x89PNG\r\n\x1a\n") {
            return false;
        }
        $colorType = ord($bytes[25]);
        if ($colorType === 4 || $colorType === 6) {
            return true;
        }
        return strpos($bytes, 'tRNS') !== false;
    }
}

if (!function_exists('top_room_frames_gif_info')) {
    /** @return array{alpha:bool,animated:bool} */
    function top_room_frames_gif_info(string $bytes): array
    {
        $alpha = false;
        $frames = 0;
        $len = strlen($bytes);
        $i = 0;
        while ($i < $len - 2) {
            $b = ord($bytes[$i]);
            if ($b === 0x2C) {
                $frames++;
                $i++;
                continue;
            }
            if ($b === 0x21 && ord($bytes[$i + 1]) === 0xF9 && $i + 4 < $len) {
                $packed = ord($bytes[$i + 3]);
                if (($packed & 0x01) === 0x01) {
                    $alpha = true;
                }
            }
            $i++;
        }
        return ['alpha' => $alpha, 'animated' => $frames > 1];
    }
}

if (!function_exists('top_room_frames_webp_info')) {
    /** @return array{ok:bool,alpha:bool,animated:bool,width:int,height:int} */
    function top_room_frames_webp_info(string $bytes): array
    {
        $fail = ['ok' => false, 'alpha' => false, 'animated' => false, 'width' => 0, 'height' => 0];
        if (strlen($bytes) < 16 || substr($bytes, 0, 4) !== 'RIFF' || substr($bytes, 8, 4) !== 'WEBP') {
            return $fail;
        }
        $alpha = false;
        $animated = false;
        $width = 0;
        $height = 0;
        $i = 12;
        $len = strlen($bytes);
        while ($i + 8 <= $len) {
            $fourcc = substr($bytes, $i, 4);
            $size = unpack('V', substr($bytes, $i + 4, 4))[1];
            $data = substr($bytes, $i + 8, $size);
            if ($fourcc === 'VP8X' && strlen($data) >= 10) {
                $flags = ord($data[0]);
                $alpha = $alpha || (($flags & 0x10) === 0x10);
                $animated = $animated || (($flags & 0x02) === 0x02);
                $width = 1 + (ord($data[4]) | (ord($data[5]) << 8) | (ord($data[6]) << 16));
                $height = 1 + (ord($data[7]) | (ord($data[8]) << 8) | (ord($data[9]) << 16));
            } elseif ($fourcc === 'ALPH') {
                $alpha = true;
            } elseif ($fourcc === 'ANIM') {
                $animated = true;
            } elseif ($fourcc === 'VP8L' && strlen($data) >= 5 && ord($data[0]) === 0x2F) {
                $bits = unpack('V', substr($data, 1, 4))[1];
                $width = ($bits & 0x3FFF) + 1;
                $height = (($bits >> 14) & 0x3FFF) + 1;
                $alpha = $alpha || ((($bits >> 28) & 1) === 1);
            } elseif ($fourcc === 'VP8 ' && strlen($data) >= 10) {
                $width = unpack('v', substr($data, 6, 2))[1] & 0x3FFF;
                $height = unpack('v', substr($data, 8, 2))[1] & 0x3FFF;
            }
            $i += 8 + $size + ($size & 1);
        }
        if ($width < 1 || $height < 1) {
            $info = @getimagesizefromstring($bytes);
            if (is_array($info)) {
                $width = (int) $info[0];
                $height = (int) $info[1];
            }
        }
        return [
            'ok' => $width > 0 && $height > 0,
            'alpha' => $alpha,
            'animated' => $animated,
            'width' => $width,
            'height' => $height,
        ];
    }
}

if (!function_exists('top_room_frames_validate_file')) {
    /**
     * @return array{ok:bool,message?:string,ext?:string,animated?:bool,width?:int,height?:int,warnings?:list<string>}
     */
    function top_room_frames_validate_file(string $tmpPath, string $origName, int $size): array
    {
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowed = ['svga', 'webp', 'gif', 'png'];
        if (!in_array($ext, $allowed, true)) {
            return ['ok' => false, 'message' => 'Use SVGA 2.x, WEBP, GIF, or PNG. JPG, MP4, SVG, and Lottie JSON are not supported.'];
        }
        if ($size <= 0 || !is_file($tmpPath)) {
            return ['ok' => false, 'message' => 'Upload failed. Choose a frame file and try again.'];
        }

        $bytes = file_get_contents($tmpPath);
        if ($bytes === false || $bytes === '') {
            return ['ok' => false, 'message' => 'Could not read the uploaded file.'];
        }

        $warnings = [];
        $animated = false;
        $width = 0;
        $height = 0;

        if ($ext === 'svga') {
            $svga = top_room_frames_parse_svga2($bytes);
            if (empty($svga['ok'])) {
                return ['ok' => false, 'message' => (string) ($svga['message'] ?? 'Invalid SVGA file.')];
            }
            $animated = true;
            $width = (int) $svga['width'];
            $height = (int) $svga['height'];
            $fps = (int) ($svga['fps'] ?? 0);
            $frames = (int) ($svga['frames'] ?? 0);
            if ($fps > 0 && ($fps < 15 || $fps > 24)) {
                $warnings[] = 'Suggested frame rate is 15–24 fps (this file is ' . $fps . ' fps).';
            }
            if ($fps > 0 && $frames > 0) {
                $seconds = $frames / $fps;
                if ($seconds < 2 || $seconds > 4) {
                    $warnings[] = 'Suggested loop is 2–4 seconds (this file is about ' . round($seconds, 1) . ' s).';
                }
            }
        } elseif ($ext === 'png') {
            if (substr($bytes, 0, 8) !== "\x89PNG\r\n\x1a\n") {
                return ['ok' => false, 'message' => 'File is not a valid PNG.'];
            }
            $info = @getimagesizefromstring($bytes);
            if (!is_array($info)) {
                return ['ok' => false, 'message' => 'Could not read PNG dimensions.'];
            }
            $width = (int) $info[0];
            $height = (int) $info[1];
            if (!top_room_frames_png_has_alpha($bytes)) {
                return ['ok' => false, 'message' => 'PNG must have a transparent background.'];
            }
        } elseif ($ext === 'gif') {
            if (substr($bytes, 0, 6) !== 'GIF87a' && substr($bytes, 0, 6) !== 'GIF89a') {
                return ['ok' => false, 'message' => 'File is not a valid GIF.'];
            }
            $info = @getimagesizefromstring($bytes);
            if (!is_array($info)) {
                return ['ok' => false, 'message' => 'Could not read GIF dimensions.'];
            }
            $width = (int) $info[0];
            $height = (int) $info[1];
            $gif = top_room_frames_gif_info($bytes);
            $animated = $gif['animated'];
            if (!$gif['alpha']) {
                return ['ok' => false, 'message' => 'GIF must have a transparent background.'];
            }
        } else {
            $webp = top_room_frames_webp_info($bytes);
            if (empty($webp['ok'])) {
                return ['ok' => false, 'message' => 'File is not a valid WEBP.'];
            }
            $width = (int) $webp['width'];
            $height = (int) $webp['height'];
            $animated = (bool) $webp['animated'];
            if (!$webp['alpha']) {
                return ['ok' => false, 'message' => 'WEBP must have a transparent background.'];
            }
        }

        if ($width < 64 || $height < 64 || $width > 2048 || $height > 2048) {
            return ['ok' => false, 'message' => 'Frame dimensions must be between 64 and 2048 px. This file is ' . $width . '×' . $height . '.'];
        }
        if ($width !== $height) {
            $warnings[] = 'Frame is non-square (' . $width . '×' . $height . ').';
        }
        if ($width < 384 || $width > 768 || $height < 384 || $height > 768) {
            $warnings[] = 'Recommended size is 384–768 px (this file is ' . $width . '×' . $height . ').';
        }

        $limit = $animated ? 1048576 : 307200;
        $limitLabel = $animated ? '1 MB' : '300 KB';
        if ($size > $limit) {
            return ['ok' => false, 'message' => ($animated ? 'Animated' : 'Static') . ' frames must be ' . $limitLabel . ' or smaller. This file is ' . round($size / 1024) . ' KB.'];
        }
        if ($animated && $size > 512000) {
            $warnings[] = 'Aim for under 500 KB so the frame loads quickly.';
        }

        return [
            'ok' => true,
            'ext' => $ext,
            'animated' => $animated,
            'width' => $width,
            'height' => $height,
            'warnings' => $warnings,
        ];
    }
}

if (!function_exists('top_room_frames_local_path_from_url')) {
    function top_room_frames_local_path_from_url(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        $path = parse_url($url, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            $path = $url;
        }
        $path = str_replace('\\', '/', $path);
        if (!preg_match('#/uploads/top_room_frames/([A-Za-z0-9._-]+)$#', $path, $m)) {
            return null;
        }
        return top_room_frames_upload_dir() . '/' . $m[1];
    }
}

if (!function_exists('top_room_frames_save_upload')) {
    /**
     * @return array{ok:bool,message:string,warnings?:list<string>}
     */
    function top_room_frames_save_upload(mysqli $conn, int $rank, array $file, string $adminName): array
    {
        if ($rank < 1 || $rank > 3) {
            return ['ok' => false, 'message' => 'Rank must be 1, 2, or 3.'];
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'message' => 'Upload failed (error code ' . (int) ($file['error'] ?? 0) . ').'];
        }
        $check = top_room_frames_validate_file(
            (string) ($file['tmp_name'] ?? ''),
            (string) ($file['name'] ?? ''),
            (int) ($file['size'] ?? 0)
        );
        if (empty($check['ok'])) {
            return ['ok' => false, 'message' => (string) ($check['message'] ?? 'Invalid frame file.')];
        }
        if (!top_room_frames_ensure_schema($conn)) {
            return ['ok' => false, 'message' => 'Database error: could not prepare top room frames table.'];
        }

        $dir = top_room_frames_upload_dir();
        $name = 'top' . $rank . '_' . bin2hex(random_bytes(4)) . '.' . $check['ext'];
        $dest = $dir . '/' . $name;
        if (!move_uploaded_file((string) $file['tmp_name'], $dest) && !rename((string) $file['tmp_name'], $dest)) {
            return ['ok' => false, 'message' => 'Could not save the uploaded file. Check folder permissions.'];
        }
        @chmod($dest, 0644);

        $url = top_room_frames_public_base() . '/uploads/top_room_frames/' . $name;
        $prev = null;
        $stmt = $conn->prepare('SELECT frame_url FROM top_room_frames WHERE `rank` = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $rank);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $prev = $row['frame_url'] ?? null;
        }

        $stmt = $conn->prepare('UPDATE top_room_frames SET frame_url = ?, updated_at = NOW(), updated_by = ? WHERE `rank` = ?');
        if (!$stmt) {
            @unlink($dest);
            return ['ok' => false, 'message' => 'Database error: could not save frame URL.'];
        }
        $stmt->bind_param('ssi', $url, $adminName, $rank);
        $ok = $stmt->execute();
        $stmt->close();
        if (!$ok) {
            @unlink($dest);
            return ['ok' => false, 'message' => 'Database error: could not save frame URL.'];
        }

        $old = top_room_frames_local_path_from_url(is_string($prev) ? $prev : null);
        if ($old && is_file($old) && realpath($old) !== realpath($dest)) {
            @unlink($old);
        }

        $msg = 'Top ' . $rank . ' frame saved.';
        $warnings = $check['warnings'] ?? [];
        if ($warnings) {
            $msg .= ' ' . implode(' ', $warnings);
        }
        return ['ok' => true, 'message' => $msg, 'warnings' => $warnings];
    }
}

if (!function_exists('top_room_frames_clear_rank')) {
    /** @return array{ok:bool,message:string} */
    function top_room_frames_clear_rank(mysqli $conn, int $rank, string $adminName): array
    {
        if ($rank < 1 || $rank > 3) {
            return ['ok' => false, 'message' => 'Rank must be 1, 2, or 3.'];
        }
        if (!top_room_frames_ensure_schema($conn)) {
            return ['ok' => false, 'message' => 'Database error: could not prepare top room frames table.'];
        }
        $prev = null;
        $stmt = $conn->prepare('SELECT frame_url FROM top_room_frames WHERE `rank` = ? LIMIT 1');
        if ($stmt) {
            $stmt->bind_param('i', $rank);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $prev = $row['frame_url'] ?? null;
        }
        $stmt = $conn->prepare('UPDATE top_room_frames SET frame_url = NULL, updated_at = NOW(), updated_by = ? WHERE `rank` = ?');
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Database error: could not clear frame.'];
        }
        $stmt->bind_param('si', $adminName, $rank);
        $ok = $stmt->execute();
        $stmt->close();
        if (!$ok) {
            return ['ok' => false, 'message' => 'Database error: could not clear frame.'];
        }
        $old = top_room_frames_local_path_from_url(is_string($prev) ? $prev : null);
        if ($old && is_file($old)) {
            @unlink($old);
        }
        return ['ok' => true, 'message' => 'Top ' . $rank . ' is using the app default frame.'];
    }
}
