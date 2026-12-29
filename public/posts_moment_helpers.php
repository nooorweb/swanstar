<?php
/**
 * Moments / Posts contract helpers (HTTP + posts_websocket.php).
 * Do not restart sockets from this file.
 */

if (!function_exists('posts_moment_ensure_schema')) {
    function posts_moment_ensure_schema(mysqli $conn): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        try {
            $cols = [
                'country' => "ALTER TABLE user_posts ADD COLUMN country VARCHAR(100) NULL DEFAULT NULL AFTER visibility",
                'country_code' => "ALTER TABLE user_posts ADD COLUMN country_code VARCHAR(16) NULL DEFAULT NULL AFTER country",
                'duration' => "ALTER TABLE user_posts ADD COLUMN duration DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER country_code",
            ];
            foreach ($cols as $column => $sql) {
                $check = @$conn->query("SHOW COLUMNS FROM user_posts LIKE '{$column}'");
                if ($check && $check->num_rows === 0) {
                    @$conn->query($sql);
                }
            }
            $indexes = [
                'idx_user_posts_country_code' => 'country_code',
                'idx_user_posts_created' => 'created_at',
            ];
            foreach ($indexes as $idxName => $col) {
                $check = @$conn->query("SHOW INDEX FROM user_posts WHERE Key_name = '{$idxName}'");
                if ($check && $check->num_rows === 0) {
                    @$conn->query("ALTER TABLE user_posts ADD INDEX {$idxName} ({$col})");
                }
            }
        } catch (Throwable $e) {
            // Never crash posts WS on schema races (duplicate column/index).
        }
    }
}

if (!function_exists('posts_moment_resolve_user_id')) {
    function posts_moment_resolve_user_id(mysqli $conn, $ref): int
    {
        if (!function_exists('unique_id_resolve_user_id')) {
            @require_once __DIR__ . '/unique_id_history_helpers.php';
        }
        if (function_exists('unique_id_resolve_user_id')) {
            $id = unique_id_resolve_user_id($conn, $ref);
            if ($id > 0) {
                return $id;
            }
        }
        return (int) $ref;
    }
}

if (!function_exists('posts_moment_country_code')) {
    function posts_moment_country_code($raw): string
    {
        $s = strtolower(trim((string) $raw));
        $s = preg_replace('/\s+/', ' ', $s) ?? '';
        if ($s === '') {
            return '';
        }
        if (!function_exists('game_win_country_alias_map')) {
            @require_once __DIR__ . '/game_win_helper.php';
        }
        if (function_exists('game_win_country_alias_map')) {
            $map = game_win_country_alias_map();
            if (isset($map[$s])) {
                return (string) $map[$s];
            }
        }
        if (preg_match('/^[a-z]{2}$/', $s)) {
            return strtoupper($s);
        }
        return strtoupper(substr($s, 0, 16));
    }
}

if (!function_exists('posts_moment_https_url')) {
    function posts_moment_https_url($path, bool $avatarFallback = false)
    {
        if (!function_exists('getFullUrl')) {
            if (!function_exists('shaheen_public_url')) {
                @require_once __DIR__ . '/shaheen_public_url.php';
            }
            $url = function_exists('shaheen_public_url') ? shaheen_public_url($path) : $path;
        } else {
            $url = getFullUrl($path);
        }
        if (is_string($url) && $url !== '' && preg_match('#^https?://#i', $url)) {
            if (stripos($url, 'http://') === 0) {
                $url = 'https://' . substr($url, 7);
            }
            return $url;
        }
        if ($avatarFallback) {
            if (!function_exists('shaheen_public_url')) {
                @require_once __DIR__ . '/shaheen_public_url.php';
            }
            $fallback = function_exists('shaheen_public_url')
                ? shaheen_public_url('uploads/default_avatar.png')
                : '';
            if (is_string($fallback) && $fallback !== '') {
                if (stripos($fallback, 'http://') === 0) {
                    $fallback = 'https://' . substr($fallback, 7);
                }
                return $fallback;
            }
        }
        return $url ?: null;
    }
}

if (!function_exists('posts_moment_has_media')) {
    function posts_moment_has_media(?string $mediaUrl, ?string $mediaType): bool
    {
        $url = trim((string) $mediaUrl);
        $type = strtolower(trim((string) $mediaType));
        if ($url === '' || strtolower($url) === 'null') {
            return false;
        }
        if (in_array($type, ['text', 'caption', 'none'], true)) {
            return false;
        }
        return true;
    }
}

if (!function_exists('posts_moment_media_sql')) {
    function posts_moment_media_sql(string $alias = 'p'): string
    {
        $a = preg_replace('/[^a-zA-Z0-9_]/', '', $alias) ?: 'p';
        return "{$a}.media_url IS NOT NULL AND TRIM({$a}.media_url) <> '' AND LOWER(IFNULL({$a}.media_type,'')) NOT IN ('text','caption','none')";
    }
}

if (!function_exists('posts_moment_format_post')) {
    function posts_moment_format_post(array $row, bool $isLiked): array
    {
        $duration = (float) ($row['duration'] ?? 0);
        $country = trim((string) ($row['post_country'] ?? $row['country'] ?? ''));
        $code = trim((string) ($row['post_country_code'] ?? $row['country_code'] ?? ''));
        if ($code === '' && $country !== '') {
            $code = posts_moment_country_code($country);
        }
        $username = (string) ($row['username'] ?? '');
        if ($username === '') {
            $username = (string) ($row['name'] ?? 'User');
        }
        return [
            'id' => (int) ($row['id'] ?? 0),
            'user_id' => (int) ($row['user_id'] ?? 0),
            'username' => $username,
            'user_name' => (string) ($row['name'] ?? $username),
            'profile_url' => posts_moment_https_url($row['profile_url'] ?? null, true),
            'caption' => (string) ($row['caption'] ?? ''),
            'media_url' => posts_moment_https_url($row['media_url'] ?? null, false),
            'media_type' => (string) ($row['media_type'] ?? ''),
            'likes_count' => (int) ($row['likes_count_live'] ?? $row['likes_count'] ?? 0),
            'comments_count' => (int) ($row['comments_count_live'] ?? $row['comments_count'] ?? 0),
            'is_liked' => $isLiked ? 1 : 0,
            'created_at' => (string) ($row['created_at'] ?? ''),
            'country' => $country,
            'country_code' => $code,
            'duration' => $duration,
        ];
    }
}

if (!function_exists('posts_moment_counts')) {
    function posts_moment_counts(mysqli $conn, int $postId, int $viewerId): array
    {
        $likes = 0;
        $comments = 0;
        $liked = false;
        $stmt = $conn->prepare('SELECT COUNT(*) AS c FROM post_likes WHERE post_id = ?');
        if ($stmt) {
            $stmt->bind_param('i', $postId);
            $stmt->execute();
            $likes = (int) ($stmt->get_result()->fetch_assoc()['c'] ?? 0);
            $stmt->close();
        }
        $stmt = $conn->prepare('SELECT COUNT(*) AS c FROM post_comments WHERE post_id = ?');
        if ($stmt) {
            $stmt->bind_param('i', $postId);
            $stmt->execute();
            $comments = (int) ($stmt->get_result()->fetch_assoc()['c'] ?? 0);
            $stmt->close();
        }
        if ($viewerId > 0) {
            $stmt = $conn->prepare('SELECT id FROM post_likes WHERE post_id = ? AND user_id = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('ii', $postId, $viewerId);
                $stmt->execute();
                $liked = $stmt->get_result()->num_rows > 0;
                $stmt->close();
            }
        }
        return ['likes' => $likes, 'comments' => $comments, 'liked' => $liked];
    }
}

if (!function_exists('posts_moment_limit_offset')) {
    function posts_moment_limit_offset(array $data): array
    {
        $limit = (int) ($data['limit'] ?? 20);
        if ($limit <= 0) {
            $limit = 20;
        }
        $limit = min(50, $limit);
        if (isset($data['offset'])) {
            $offset = max(0, (int) $data['offset']);
        } else {
            $page = max(1, (int) ($data['page'] ?? 1));
            $offset = ($page - 1) * $limit;
        }
        return [$limit, $offset];
    }
}

/** @return array{has_more:bool,limit:int,offset:int,pagination:array{has_more:bool,limit:int,offset:int}} */
if (!function_exists('posts_moment_pagination_meta')) {
    function posts_moment_pagination_meta(int $limit, int $offset, bool $hasMore): array
    {
        return [
            'has_more' => $hasMore,
            'limit' => $limit,
            'offset' => $offset,
            'pagination' => [
                'has_more' => $hasMore,
                'limit' => $limit,
                'offset' => $offset,
            ],
        ];
    }
}

/** Prefer client country fields, then profile. */
if (!function_exists('posts_moment_viewer_country')) {
    function posts_moment_viewer_country(array $data, array $viewer): array
    {
        $code = strtolower(trim((string) ($data['country_code'] ?? '')));
        $name = strtolower(trim((string) ($data['country'] ?? '')));
        if ($code === '') {
            $code = strtolower(trim((string) ($viewer['country_code'] ?? '')));
        }
        if ($name === '') {
            $name = strtolower(trim((string) ($viewer['country'] ?? '')));
        }
        if ($code === '' && $name !== '' && function_exists('posts_moment_country_code')) {
            $code = strtolower(posts_moment_country_code($name));
        }
        return [$code, $name];
    }
}

if (!function_exists('posts_moment_is_following_feed')) {
    function posts_moment_is_following_feed(array $data): bool
    {
        $feedType = strtolower(trim((string) ($data['feed_type'] ?? $data['type'] ?? '')));
        if ($feedType === 'following') {
            return true;
        }
        $flag = $data['following_only'] ?? false;
        return $flag === true || $flag === 1 || $flag === '1' || $flag === 'true';
    }
}

if (!function_exists('posts_moment_load_feed')) {
    /**
     * Shared moments feed for posts WS and seat WS (app sometimes sends get_feed on 8083).
     * @return array{ok:bool,message?:string,posts?:array,feed_type?:string,limit?:int,offset?:int,has_more?:bool}
     */
    function posts_moment_load_feed(mysqli $db, array $data): array
    {
        if (!function_exists('shaheen_public_url')) {
            @require_once __DIR__ . '/shaheen_public_url.php';
        }
        posts_moment_ensure_schema($db);
        $userId = posts_moment_resolve_user_id($db, $data['user_id'] ?? $data['unique_user_id'] ?? 0);
        if ($userId <= 0) {
            return ['ok' => false, 'message' => 'user_id is required'];
        }
        $viewer = ['country' => '', 'country_code' => ''];
        $st = $db->prepare('SELECT country FROM users WHERE id = ? OR unique_user_id = ? LIMIT 1');
        if ($st) {
            $st->bind_param('ii', $userId, $userId);
            $st->execute();
            $row = $st->get_result()->fetch_assoc();
            $st->close();
            if ($row) {
                $viewer['country'] = (string) ($row['country'] ?? '');
            } else {
                return ['ok' => false, 'message' => 'User not found'];
            }
        }
        [$code, $countryName] = posts_moment_viewer_country($data, $viewer);
        [$limit, $offset] = posts_moment_limit_offset($data);
        $followingOnly = posts_moment_is_following_feed($data);
        $mediaSql = posts_moment_media_sql('p');
        // Country-scoped by default when viewer/request has country. Opt out: feed_scope=global
        $scope = strtolower(trim((string) ($data['feed_scope'] ?? $data['scope'] ?? '')));
        $wantGlobal = $scope === 'global' || $scope === 'all' || $scope === 'worldwide';
        $filterByCountry = !$wantGlobal && ($code !== '' || $countryName !== '');
        $countrySql = '';
        if ($filterByCountry) {
            $countrySql = "AND (
                LOWER(TRIM(IFNULL(p.country_code,''))) = ?
                OR LOWER(TRIM(IFNULL(p.country,''))) = ?
                OR LOWER(TRIM(IFNULL(p.country,''))) = ?
                OR LOWER(TRIM(IFNULL(u.country,''))) = ?
                OR LOWER(TRIM(IFNULL(u.country,''))) = ?
            )";
        }
        $followJoin = '';
        if ($followingOnly) {
            $followJoin = 'INNER JOIN user_follows uf ON uf.following_id = p.user_id AND uf.follower_id = ?';
        }
        $fetchLimit = $limit + 1;
        $query = "SELECT p.*, u.username, u.name, u.profile_url,
                         p.country AS post_country, p.country_code AS post_country_code
                  FROM user_posts p
                  LEFT JOIN users u ON u.id = p.user_id
                  {$followJoin}
                  WHERE p.is_active = 1 AND p.visibility = 'public'
                    AND {$mediaSql}
                    {$countrySql}
                  ORDER BY p.created_at DESC
                  LIMIT ? OFFSET ?";
        $stmt = $db->prepare($query);
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Database error'];
        }
        if ($filterByCountry) {
            $c1 = $code;
            $c2 = $countryName !== '' ? $countryName : $code;
            $c3 = $code;
            $c4 = $countryName !== '' ? $countryName : $code;
            $c5 = $code;
            if ($followingOnly) {
                $stmt->bind_param('isssssii', $userId, $c1, $c2, $c3, $c4, $c5, $fetchLimit, $offset);
            } else {
                $stmt->bind_param('sssssii', $c1, $c2, $c3, $c4, $c5, $fetchLimit, $offset);
            }
        } elseif ($followingOnly) {
            $stmt->bind_param('iii', $userId, $fetchLimit, $offset);
        } else {
            $stmt->bind_param('ii', $fetchLimit, $offset);
        }
        $stmt->execute();
        $result = $stmt->get_result();
        if (!$result) {
            $stmt->close();
            return ['ok' => false, 'message' => 'Database error'];
        }
        $postsRows = [];
        $postIds = [];
        while ($row = $result->fetch_assoc()) {
            $postsRows[] = $row;
            $postIds[] = (int) $row['id'];
        }
        $stmt->close();

        $likesMap = [];
        $commentsMap = [];
        $likedMap = [];
        
        if (!empty($postIds)) {
            $idsStr = implode(',', $postIds);
            
            // Bulk fetch likes count
            $lRes = $db->query("SELECT post_id, COUNT(*) as c FROM post_likes WHERE post_id IN ($idsStr) GROUP BY post_id");
            if ($lRes) {
                while ($lRow = $lRes->fetch_assoc()) {
                    $likesMap[(int)$lRow['post_id']] = (int) $lRow['c'];
                }
            }
            
            // Bulk fetch comments count
            $cRes = $db->query("SELECT post_id, COUNT(*) as c FROM post_comments WHERE post_id IN ($idsStr) GROUP BY post_id");
            if ($cRes) {
                while ($cRow = $cRes->fetch_assoc()) {
                    $commentsMap[(int)$cRow['post_id']] = (int) $cRow['c'];
                }
            }
            
            // Bulk fetch viewer likes
            if ($userId > 0) {
                $vRes = $db->query("SELECT post_id FROM post_likes WHERE user_id = $userId AND post_id IN ($idsStr)");
                if ($vRes) {
                    while ($vRow = $vRes->fetch_assoc()) {
                        $likedMap[(int)$vRow['post_id']] = true;
                    }
                }
            }
        }

        $posts = [];
        foreach ($postsRows as $row) {
            $pId = (int) $row['id'];
            $row['likes_count_live'] = $likesMap[$pId] ?? 0;
            $row['comments_count_live'] = $commentsMap[$pId] ?? 0;
            $posts[] = posts_moment_format_post($row, isset($likedMap[$pId]));
        }
        $hasMore = count($posts) > $limit;
        if ($hasMore) {
            $posts = array_slice($posts, 0, $limit);
        }
        return array_merge([
            'ok' => true,
            'posts' => $posts,
            'feed_type' => $followingOnly ? 'following' : 'for_you',
        ], posts_moment_pagination_meta($limit, $offset, $hasMore));
    }
}
