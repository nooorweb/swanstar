<?php
/**
 * Owner must approve an agency before it is created or assigned under BD / Super Admin / staff.
 * Pending requests live in agency_creation_requests — not in agencies / bd_agencies.
 */

if (!function_exists('agency_approval_ensure_schema')) {
    function agency_approval_ensure_schema(mysqli $conn): void
{
    return;
}
}

if (!function_exists('agency_approval_private_message_types')) {
    /** Personal Super Assistant cards — never show in Admin_Message_API / history feeds. */
    function agency_approval_private_message_types(): array
    {
        return [
            'agency_created',
            'agency_approval_pending',
            'agency_approval_pending',
            'agency_approval_rejected',
            'agency_invite',
            'agency_invite',
        ];
    }
}

if (!function_exists('agency_approval_staff_role_key')) {
    /** Canonical stored key: manager | assistant_manager | super_admin | admin | bd */
    function agency_approval_staff_role_key(string $role): string
    {
        $role = strtolower(trim($role));
        $role = str_replace(['-', ' '], '_', $role);
        $compact = preg_replace('/[^a-z0-9]+/', '', $role) ?? '';
        if ($role === 'manager' || $compact === 'manager' || $compact === 'generalmanager' || $compact === 'mgr') {
            return 'manager';
        }
        if ($role === 'assistant_manager' || $role === 'assistantmanager' || $role === 'assistant' || $role === 'am' || $compact === 'assistantmanager' || $compact === 'assistant') {
            return 'assistant_manager';
        }
        if ($role === 'super_admin' || $compact === 'superadmin' || strpos($compact, 'superadmin') !== false) {
            return 'super_admin';
        }
        if ($role === 'bd' || $compact === 'bd' || $role === 'business_developer' || $compact === 'bdadmin') {
            return 'bd';
        }
        if ($role === 'admin' || $compact === 'admin' || $compact === 'subadmin' || $compact === 'subadminuser') {
            return 'admin';
        }
        return $role;
    }
}

if (!function_exists('agency_approval_role_label')) {
    function agency_approval_role_label(string $role): string
    {
        $key = function_exists('agency_approval_staff_role_key')
            ? agency_approval_staff_role_key($role)
            : strtolower(trim($role));
        $map = [
            'bd' => 'BD',
            'super_admin' => 'Super Admin',
            'admin' => 'Admin',
            'assistant' => 'Assistant',
            'manager' => 'Assistant',
            'assistant_manager' => 'Assistant',
        ];
        return $map[$key] ?? ($key !== '' ? ucwords(str_replace('_', ' ', $key)) : 'Staff');
    }
}

if (!function_exists('agency_approval_infer_role')) {
    function agency_approval_infer_role(mysqli $conn, int $staffId, string $given = ''): string
    {
        $given = strtolower(trim($given));
        if ($given !== '') {
            return agency_approval_staff_role_key($given);
        }
        $helper = __DIR__ . '/flutter_staff_helper.php';
        if ($staffId > 0 && is_file($helper)) {
            require_once $helper;
        }
        if ($staffId > 0 && function_exists('flutter_staff_role_keys')) {
            $keys = flutter_staff_role_keys($conn, $staffId);
            // Prefer higher hats — never default a multi-role user to BD.
            foreach (['manager', 'assistant_manager', 'assistant', 'super_admin', 'admin', 'bd'] as $k) {
                if (in_array($k, $keys, true)) {
                    return agency_approval_staff_role_key($k);
                }
            }
            if ($keys !== []) {
                return agency_approval_staff_role_key((string) $keys[0]);
            }
        }
        return '';
    }
}

if (!function_exists('agency_approval_open_statuses')) {
    /** @return list<string> */
    function agency_approval_open_statuses(): array
    {
        return ['pending', 'pending_admin', 'pending_owner'];
    }
}

if (!function_exists('agency_approval_status_is_open')) {
    function agency_approval_status_is_open(string $status): bool
    {
        return in_array($status, agency_approval_open_statuses(), true);
    }
}

if (!function_exists('agency_approval_category_label')) {
    function agency_approval_category_label(array $row): string
    {
        $roleLabel = agency_approval_role_label((string) ($row['created_by_role'] ?? ''));
        $category = trim((string) ($row['category'] ?? ''));
        if ($category === '') {
            return $roleLabel;
        }
        $catKey = agency_approval_staff_role_key($category);
        if (in_array($catKey, ['admin', 'bd', 'super_admin', 'assistant'], true)) {
            return agency_approval_role_label($category);
        }
        return $category;
    }
}

if (!function_exists('agency_approval_shared_fields')) {
    /**
     * Same fields on Super Assistant inbox row and FCM.
     *
     * @return array<string,mixed>
     */
    function agency_approval_shared_fields(array $row, string $messageType, array $copy): array
    {
        $status = (string) ($row['status'] ?? 'pending');
        $open = agency_approval_status_is_open($status);
        $roleLabel = agency_approval_role_label((string) ($row['created_by_role'] ?? ''));
        $category = agency_approval_category_label($row);
        return [
            'title' => (string) ($copy['title'] ?? ''),
            'content' => (string) ($copy['content'] ?? ''),
            'sender_name' => 'Super Assistant Manager',
            'agency_name' => (string) ($row['agency_name'] ?? ''),
            'agency_code' => (string) ($row['agency_code'] ?? ''),
            'owner_id' => agency_approval_owner_display_id($row),
            'request_id' => (int) ($row['id'] ?? $row['request_id'] ?? 0),
            'can_approve' => $open,
            'can_reject' => $open,
            'status' => $open ? 'pending' : $status,
            'created_by_role' => $roleLabel,
            'category' => $category,
            'message_type' => $messageType,
            'type' => $messageType,
        ];
    }
}

if (!function_exists('agency_approval_normalize_role_key')) {
    function agency_approval_normalize_role_key(string $name): string
    {
        if (function_exists('flutter_staff_normalize_role')) {
            return flutter_staff_normalize_role($name);
        }
        $name = strtolower(trim($name));
        return preg_replace('/[^a-z0-9]+/', '', $name) ?? '';
    }
}

if (!function_exists('agency_approval_find_admin_user_ids')) {
    /**
     * Flutter Admin / Super Admin users who receive the Super Assistant Manager pending notice.
     *
     * @return list<int>
     */
    function agency_approval_find_admin_user_ids(mysqli $conn, string $country = ''): array
    {
        $sql = "
            SELECT DISTINCT u.id, u.country, r.name
            FROM user_roles ur
            INNER JOIN roles r ON r.id = ur.role_id
            INNER JOIN users u ON u.id = ur.user_id
        ";
        $res = @$conn->query($sql);
        if (!$res) {
            return [];
        }
        $countryNorm = strtolower(trim($country));
        $isGlobal = ($countryNorm === '' || $countryNorm === 'global');
        $matched = [];
        $fallback = [];
        while ($row = $res->fetch_assoc()) {
            $n = agency_approval_normalize_role_key((string) ($row['name'] ?? ''));
            $isAdmin = ($n === 'admin' || $n === 'subadmin' || $n === 'subadminuser'
                || $n === 'superadmin' || strpos($n, 'superadmin') !== false);
            if (!$isAdmin) {
                continue;
            }
            $uid = (int) ($row['id'] ?? 0);
            if ($uid <= 0) {
                continue;
            }
            $fallback[$uid] = true;
            $uc = strtolower(trim((string) ($row['country'] ?? '')));
            if ($isGlobal || $uc === '' || $uc === 'global' || $uc === $countryNorm) {
                $matched[$uid] = true;
            }
        }
        $ids = array_keys($matched);
        if ($ids === []) {
            $ids = array_keys($fallback);
        }
        return $ids;
    }
}

if (!function_exists('agency_approval_owner_display_id')) {
    function agency_approval_owner_display_id(array $row): string
    {
        $unique = trim((string) ($row['owner_unique_id'] ?? ''));
        if ($unique !== '') {
            return $unique;
        }
        $id = (int) ($row['owner_user_id'] ?? $row['user_id'] ?? 0);
        return $id > 0 ? (string) $id : '';
    }
}

if (!function_exists('agency_approval_fetch_owner')) {
    function agency_approval_fetch_owner(mysqli $conn, int $userId): array
    {
        if ($userId <= 0) {
            return ['id' => 0, 'unique_user_id' => '', 'username' => '', 'country' => ''];
        }
        $stmt = $conn->prepare('SELECT id, unique_user_id, username, country FROM users WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return ['id' => $userId, 'unique_user_id' => '', 'username' => '', 'country' => ''];
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?: [];
        $stmt->close();
        return [
            'id' => (int) ($row['id'] ?? $userId),
            'unique_user_id' => trim((string) ($row['unique_user_id'] ?? '')),
            'username' => (string) ($row['username'] ?? ''),
            'country' => (string) ($row['country'] ?? ''),
        ];
    }
}

if (!function_exists('agency_approval_has_agency')) {
    function agency_approval_has_agency(mysqli $conn, int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        $stmt = $conn->prepare('SELECT id FROM agencies WHERE user_id = ? LIMIT 1');
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $ok = $stmt->get_result()->num_rows > 0;
        $stmt->close();
        return $ok;
    }
}

if (!function_exists('agency_approval_find_pending')) {
    function agency_approval_find_pending(mysqli $conn, int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }
        agency_approval_ensure_schema($conn);
        $stmt = $conn->prepare("
            SELECT * FROM agency_creation_requests
            WHERE owner_user_id = ?
              AND status IN ('pending', 'pending_owner', 'pending_admin')
            ORDER BY id DESC
            LIMIT 1
        ");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('agency_approval_get_request')) {
    function agency_approval_get_request(mysqli $conn, int $requestId): ?array
    {
        if ($requestId <= 0) {
            return null;
        }
        agency_approval_ensure_schema($conn);
        $stmt = $conn->prepare('SELECT * FROM agency_creation_requests WHERE id = ? LIMIT 1');
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $requestId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}

if (!function_exists('agency_approval_pending_copy')) {
    function agency_approval_pending_copy(array $row): array
    {
        $roleLabel = agency_approval_role_label((string) ($row['created_by_role'] ?? ''));
        $name = (string) ($row['agency_name'] ?? '');
        $code = (string) ($row['agency_code'] ?? '');
        $ownerId = agency_approval_owner_display_id($row);
        $title = '⏳ Agency Approval Pending';
        $content = "A new agency creation request has been submitted by {$roleLabel}.\n\n"
            . "Agency Name: {$name}\n"
            . "Agency Code: {$code}\n"
            . "Owner ID: {$ownerId}\n"
            . "Status: Pending Approval\n\n"
            . 'Please review and approve this request. Once approved, the agency will be created successfully and the confirmation message will be shown.';
        return ['title' => $title, 'content' => $content, 'role_label' => $roleLabel];
    }
}

if (!function_exists('agency_approval_success_copy')) {
    function agency_approval_success_copy(array $row): array
    {
        $name = (string) ($row['agency_name'] ?? '');
        $code = (string) ($row['agency_code'] ?? '');
        $ownerId = agency_approval_owner_display_id($row);
        $category = trim((string) ($row['category'] ?? ''));
        if ($category === '') {
            $category = agency_approval_role_label((string) ($row['created_by_role'] ?? ''));
        }
        $title = '🎉 Agency Created Successfully!';
        $content = "Agency Name: {$name}\n"
            . "Agency Code: {$code}\n"
            . "Owner ID: {$ownerId}\n"
            . "Category: {$category}\n\n"
            . 'Your agency has been successfully created. Please keep these details safe for future management and verification.';
        return ['title' => $title, 'content' => $content, 'category' => $category];
    }
}

if (!function_exists('agency_approval_notify')) {
    /**
     * Private Assistant Manager notice for the owner (get_user_messages.php).
     *
     * @param array<string,mixed> $meta
     * @return array{ok:bool,message_id?:int,fcm?:mixed,error?:string}
     */
    function agency_approval_notify(
        mysqli $conn,
        int $userId,
        string $messageType,
        string $title,
        string $content,
        array $meta = []
    ): array {
        if ($userId <= 0 || $title === '' || $content === '') {
            return ['ok' => false, 'error' => 'invalid notify args'];
        }

        if (is_file(__DIR__ . '/unique_id_history_helpers.php')) {
            require_once __DIR__ . '/unique_id_history_helpers.php';
        }
        if (function_exists('unique_id_resolve_user_id')) {
            $resolved = unique_id_resolve_user_id($conn, $userId);
            if ($resolved > 0) {
                $userId = $resolved;
            }
        }

        agency_approval_ensure_schema($conn);

        $country = '';
        $isGlobal = 0;
        $imagePath = '';
        $targetType = 'user';
        $metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($metaJson === false) {
            $metaJson = '{}';
        }

        $hasMeta = false;
        $col = @$conn->query("SHOW COLUMNS FROM admin_messages LIKE 'metadata'");
        if ($col && $col->num_rows > 0) {
            $hasMeta = true;
        }

        $msg = null;
        if ($hasMeta) {
            $msg = $conn->prepare("
                INSERT INTO admin_messages
                    (message_type, title, content, message, image_path, country, is_global, metadata, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            if ($msg) {
                $msg->bind_param('ssssssis', $messageType, $title, $content, $content, $imagePath, $country, $isGlobal, $metaJson);
            }
        }
        if (!$msg) {
            $msg = $conn->prepare("
                INSERT INTO admin_messages
                    (message_type, title, content, message, image_path, country, is_global, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            if ($msg) {
                $msg->bind_param('ssssssi', $messageType, $title, $content, $content, $imagePath, $country, $isGlobal);
            }
        }
        if (!$msg) {
            $msg = $conn->prepare("
                INSERT INTO admin_messages
                    (message_type, title, content, image_path, country, is_global, created_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            if (!$msg) {
                return ['ok' => false, 'error' => $conn->error];
            }
            $msg->bind_param('sssssi', $messageType, $title, $content, $imagePath, $country, $isGlobal);
        }
        if (!$msg->execute()) {
            $err = $msg->error;
            $msg->close();
            return ['ok' => false, 'error' => $err];
        }
        $mid = (int) $msg->insert_id;
        $msg->close();

        @$conn->query(
            "UPDATE admin_messages SET message = '" . $conn->real_escape_string($content) . "',
             is_global = 0,
             country = '',
             target_type = 'user',
             target_user_id = " . (int) $userId . "
             WHERE id = " . (int) $mid
        );
        if ($hasMeta) {
            @$conn->query(
                "UPDATE admin_messages SET metadata = '" . $conn->real_escape_string($metaJson) . "' WHERE id = " . (int) $mid
            );
        }

        $um = $conn->prepare('INSERT INTO user_messages (user_id, message_id, is_read, created_at) VALUES (?, ?, 0, NOW())');
        if (!$um) {
            return ['ok' => false, 'error' => $conn->error, 'message_id' => $mid];
        }
        $um->bind_param('ii', $userId, $mid);
        if (!$um->execute()) {
            $err = $um->error;
            $um->close();
            return ['ok' => false, 'error' => $err, 'message_id' => $mid];
        }
        $um->close();

        $fcm = null;
        $cfgFile = __DIR__ . '/fcm_config.php';
        $fcmFile = __DIR__ . '/fcm_send_helper.php';
        if (is_file($cfgFile)) {
            require_once $cfgFile;
        }
        if (is_file($fcmFile)) {
            require_once $fcmFile;
        }
        if (function_exists('send_fcm_to_user')) {
            $payload = [
                'type' => $messageType,
                'message_type' => $messageType,
                'message_id' => (string) $mid,
                'sender_id' => '0',
                'sender_name' => (string) ($meta['sender_name'] ?? 'Super Assistant Manager'),
                'title' => $title,
                'content' => $content,
                'request_id' => (string) ($meta['request_id'] ?? ''),
                'agency_name' => (string) ($meta['agency_name'] ?? ''),
                'agency_code' => (string) ($meta['agency_code'] ?? ''),
                'owner_id' => (string) ($meta['owner_id'] ?? ''),
                'status' => (string) ($meta['status'] ?? ''),
                'created_by_role' => (string) ($meta['created_by_role'] ?? ''),
                'category' => (string) ($meta['category'] ?? ''),
                'can_approve' => !empty($meta['can_approve']) ? '1' : '0',
                'can_reject' => !empty($meta['can_reject']) ? '1' : '0',
            ];
            try {
                $fcm = send_fcm_to_user($conn, $userId, $title, $content, $payload);
            } catch (Throwable $e) {
                $fcm = ['ok' => false, 'message' => $e->getMessage()];
            }
        }

        return ['ok' => true, 'message_id' => $mid, 'fcm' => $fcm];
    }
}

if (!function_exists('agency_approval_update_pending_notice')) {
    function agency_approval_update_pending_notice(mysqli $conn, array $row, string $status, string $title, string $content, array $meta): void
    {
        $mid = (int) ($row['pending_message_id'] ?? 0);
        if ($mid <= 0) {
            return;
        }
        $meta['status'] = $status;
        $meta['can_approve'] = false;
        $meta['can_reject'] = false;
        $metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($metaJson === false) {
            $metaJson = '{}';
        }
        $type = $status === 'approved' ? 'agency_created' : 'agency_approval_rejected';
        $stmt = $conn->prepare(
            'UPDATE admin_messages SET message_type = ?, title = ?, content = ?, message = ?, metadata = ? WHERE id = ?'
        );
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('sssssi', $type, $title, $content, $content, $metaJson, $mid);
        $stmt->execute();
        $stmt->close();
    }
}

if (!function_exists('agency_queue_owner_approval')) {
    /**
     * Store a pending agency request and notify the owner. Does not insert into agencies.
     *
     * @return array{ok:bool,message:string,data:?array}
     */
    function agency_queue_owner_approval(mysqli $conn, array $opts): array
    {
        agency_approval_ensure_schema($conn);

        $userId = (int) ($opts['user_id'] ?? 0);
        $agencyName = trim((string) ($opts['agency_name'] ?? ''));
        $country = trim((string) ($opts['country'] ?? 'Global'));
        $logoUrl = $opts['logo_url'] ?? '';
        if (!is_string($logoUrl) || $logoUrl === '' || !filter_var($logoUrl, FILTER_VALIDATE_URL)) {
            $logoUrl = '';
        }
        $createdBy = (int) ($opts['created_by'] ?? 0);
        $fromPanel = !empty($opts['from_panel']);
        $createdByRole = agency_approval_infer_role($conn, $createdBy, (string) ($opts['created_by_role'] ?? ''));
        $roleLabel = agency_approval_role_label($createdByRole);
        $category = $roleLabel;
        $bdId = isset($opts['bd_id']) ? (int) $opts['bd_id'] : 0;
        $bdVoice = isset($opts['bd_voice_id']) ? (int) $opts['bd_voice_id'] : 0;

        if ($agencyName === '' || $userId <= 0) {
            return ['ok' => false, 'message' => 'Agency name and owner are required', 'data' => null];
        }
        if (agency_approval_has_agency($conn, $userId)) {
            return ['ok' => false, 'message' => 'User already has an agency', 'data' => null];
        }
        $existing = agency_approval_find_pending($conn, $userId);
        if ($existing) {
            return [
                'ok' => false,
                'message' => 'This user already has a pending agency approval request',
                'data' => agency_approval_format_row($existing),
            ];
        }

        $owner = agency_approval_fetch_owner($conn, $userId);
        $ownerUnique = (string) ($owner['unique_user_id'] ?? '');
        $agencyCode = trim((string) ($opts['agency_code'] ?? ''));
        if ($agencyCode === '') {
            $agencyCode = function_exists('generateUniqueAgencyCode')
                ? generateUniqueAgencyCode($conn)
                : str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        }

        $stmt = $conn->prepare("
            INSERT INTO agency_creation_requests
                (owner_user_id, owner_unique_id, agency_name, agency_code, country, category, logo_url,
                 created_by_admin_id, created_by_role, from_panel, pending_bd_id, pending_bd_voice_id, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())
        ");
        if (!$stmt) {
            return ['ok' => false, 'message' => 'Failed to save approval request: ' . $conn->error, 'data' => null];
        }
        $fromPanelInt = $fromPanel ? 1 : 0;
        $stmt->bind_param(
            'issssssisiii',
            $userId,
            $ownerUnique,
            $agencyName,
            $agencyCode,
            $country,
            $category,
            $logoUrl,
            $createdBy,
            $createdByRole,
            $fromPanelInt,
            $bdId,
            $bdVoice
        );
        if (!$stmt->execute()) {
            $err = $stmt->error;
            $stmt->close();
            return ['ok' => false, 'message' => 'Failed to save approval request' . ($err ? ': ' . $err : ''), 'data' => null];
        }
        $requestId = (int) $stmt->insert_id;
        $stmt->close();

        $row = agency_approval_get_request($conn, $requestId);
        if (!$row) {
            return ['ok' => false, 'message' => 'Failed to load approval request', 'data' => null];
        }
        $row['owner_unique_id'] = $ownerUnique !== '' ? $ownerUnique : (string) ($row['owner_unique_id'] ?? '');
        $row['agency_name'] = $agencyName;
        $row['agency_code'] = $agencyCode;
        $row['created_by_role'] = $createdByRole;
        $row['category'] = $category;
        $row['from_panel'] = $fromPanelInt;

        $copy = agency_approval_pending_copy($row);
        $messageType = 'agency_approval_pending';
        $meta = agency_approval_shared_fields($row, $messageType, $copy);
        $meta['notice_type'] = $messageType;
        $meta['owner_user_id'] = $userId;
        $meta['status_label'] = 'Pending Approval';
        $meta['submitted_by_role'] = $roleLabel;
        $meta['from_panel'] = $fromPanel;
        $meta['actions'] = ['approve', 'reject'];
        $meta['body'] = $copy['content'];
        $notify = ['ok' => true, 'message_id' => 0];
        if (!$fromPanel) {
            $notify = agency_approval_notify($conn, $userId, $messageType, $copy['title'], $copy['content'], $meta);
            if (!empty($notify['message_id'])) {
                $mid = (int) $notify['message_id'];
                $up = $conn->prepare('UPDATE agency_creation_requests SET pending_message_id = ?, updated_at = NOW() WHERE id = ?');
                if ($up) {
                    $up->bind_param('ii', $mid, $requestId);
                    $up->execute();
                    $up->close();
                    $row['pending_message_id'] = $mid;
                }
            }
        }

        $data = agency_approval_format_row($row);
        $data['pending'] = true;
        $data['id'] = 0;
        $data['request_id'] = $requestId;
        $data['user_id'] = $userId;
        $data['assistant_title'] = $copy['title'];
        $data['assistant_message'] = $copy['content'];
        $data['notify'] = [
            'ok' => !empty($notify['ok']),
            'message_id' => (int) ($notify['message_id'] ?? 0),
        ];

        $data['created_by_role'] = $roleLabel;
        $data['category'] = $category;

        return [
            'ok' => true,
            'message' => 'Agency approval pending. Request sent to the owner. It will not go under anyone until they approve.',
            'data' => $data,
        ];
    }
}

if (!function_exists('agency_approval_format_row')) {
    function agency_approval_format_row(array $row): array
    {
        $status = (string) ($row['status'] ?? 'pending');
        $open = agency_approval_status_is_open($status);
        if ($status === 'approved') {
            $copy = agency_approval_success_copy($row);
        } elseif ($status === 'rejected') {
            $copy = [
                'title' => 'Agency Request Rejected',
                'content' => 'You rejected the agency creation request for ' . (string) ($row['agency_name'] ?? '')
                    . '. This agency was not created and was not assigned under BD or Super Admin.',
            ];
        } else {
            $copy = agency_approval_pending_copy($row);
        }
        $roleLabel = agency_approval_role_label((string) ($row['created_by_role'] ?? ''));
        $category = agency_approval_category_label($row);
        return [
            'request_id' => (int) ($row['id'] ?? 0),
            'id' => (int) ($row['agency_id'] ?? 0),
            'agency_id' => (int) ($row['agency_id'] ?? 0),
            'user_id' => (int) ($row['owner_user_id'] ?? 0),
            'owner_user_id' => (int) ($row['owner_user_id'] ?? 0),
            'owner_unique_id' => (string) ($row['owner_unique_id'] ?? ''),
            'owner_id' => agency_approval_owner_display_id($row),
            'agency_name' => (string) ($row['agency_name'] ?? ''),
            'agency_code' => (string) ($row['agency_code'] ?? ''),
            'country' => (string) ($row['country'] ?? ''),
            'category' => $category,
            'logo_url' => (string) ($row['logo_url'] ?? ''),
            'created_by_admin_id' => (int) ($row['created_by_admin_id'] ?? 0),
            'created_by_role' => $roleLabel,
            'submitted_by' => $roleLabel,
            'from_panel' => !empty($row['from_panel']),
            'status' => $open ? 'pending' : $status,
            'pending' => $open,
            'assistant_title' => $copy['title'],
            'assistant_message' => $copy['content'],
            'created_at' => (string) ($row['created_at'] ?? ''),
            'approved_at' => $row['approved_at'] ?? null,
            'rejected_at' => $row['rejected_at'] ?? null,
        ];
    }
}

if (!function_exists('agency_insert_approved_row')) {
    /**
     * Insert into agencies and assign BD links. Used only after the owner approves.
     *
     * @return array{ok:bool,message:string,data:?array}
     */
    function agency_insert_approved_row(mysqli $conn, array $opts): array
    {
        $userId = (int) ($opts['user_id'] ?? 0);
        $agencyName = trim((string) ($opts['agency_name'] ?? ''));
        $agencyCountry = trim((string) ($opts['country'] ?? 'Global'));
        if ($agencyCountry === '') {
            $agencyCountry = 'Global';
        }
        $logoUrl = $opts['logo_url'] ?? '';
        if (!is_string($logoUrl) || $logoUrl === '' || !filter_var($logoUrl, FILTER_VALIDATE_URL)) {
            $logoUrl = '';
        }
        $createdBy = (int) ($opts['created_by'] ?? 0);
        $createdByRole = function_exists('agency_approval_staff_role_key')
            ? agency_approval_staff_role_key((string) ($opts['created_by_role'] ?? ''))
            : strtolower(trim((string) ($opts['created_by_role'] ?? '')));
        $agencyCode = trim((string) ($opts['agency_code'] ?? ''));
        if ($agencyCode === '') {
            $agencyCode = function_exists('generateUniqueAgencyCode')
                ? generateUniqueAgencyCode($conn)
                : str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        }

        if ($agencyName === '' || $userId <= 0) {
            return ['ok' => false, 'message' => 'Agency name and owner are required', 'data' => null];
        }
        if (agency_approval_has_agency($conn, $userId)) {
            return ['ok' => false, 'message' => 'User already has an agency', 'data' => null];
        }

        if ($createdBy > 0 && $createdByRole !== '') {
            $insertStmt = $conn->prepare(
                'INSERT INTO agencies (user_id, created_by_admin_id, created_by_role, agency_name, agency_code, country, logo_url, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW())'
            );
            if (!$insertStmt) {
                return ['ok' => false, 'message' => 'Failed to create agency: ' . $conn->error, 'data' => null];
            }
            $insertStmt->bind_param('iisssss', $userId, $createdBy, $createdByRole, $agencyName, $agencyCode, $agencyCountry, $logoUrl);
        } elseif ($createdBy > 0) {
            $insertStmt = $conn->prepare(
                'INSERT INTO agencies (user_id, created_by_admin_id, agency_name, agency_code, country, logo_url, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW())'
            );
            if (!$insertStmt) {
                return ['ok' => false, 'message' => 'Failed to create agency: ' . $conn->error, 'data' => null];
            }
            $insertStmt->bind_param('iissss', $userId, $createdBy, $agencyName, $agencyCode, $agencyCountry, $logoUrl);
        } else {
            $insertStmt = $conn->prepare(
                'INSERT INTO agencies (user_id, agency_name, agency_code, country, logo_url, created_at)
                 VALUES (?, ?, ?, ?, ?, NOW())'
            );
            if (!$insertStmt) {
                return ['ok' => false, 'message' => 'Failed to create agency: ' . $conn->error, 'data' => null];
            }
            $insertStmt->bind_param('issss', $userId, $agencyName, $agencyCode, $agencyCountry, $logoUrl);
        }
        if (!$insertStmt->execute()) {
            $err = $insertStmt->error;
            $insertStmt->close();
            return ['ok' => false, 'message' => 'Failed to create agency' . ($err ? ': ' . $err : ''), 'data' => null];
        }
        $newId = (int) $insertStmt->insert_id;
        $insertStmt->close();

        $bdId = isset($opts['bd_id']) ? (int) $opts['bd_id'] : 0;
        // Always try to attach under creating BD (even if bd_id was not posted).
        if (!function_exists('agency_link_to_bd')) {
            // Fallback inline link when agency_manager.php helpers are not loaded.
            $roleKey = strtolower(trim($createdByRole));
            if (function_exists('agency_approval_staff_role_key')) {
                $roleKey = agency_approval_staff_role_key($roleKey);
            }
            $isBd = ($roleKey === 'bd' || strpos($roleKey, 'bd') === 0);
            if ($bdId <= 0 && $createdBy > 0 && $isBd) {
                $stmtBd = $conn->prepare('SELECT id FROM bd_developers WHERE is_bd = 1 AND (id = ? OR user_id = ?) LIMIT 1');
                if ($stmtBd) {
                    $stmtBd->bind_param('ii', $createdBy, $createdBy);
                    $stmtBd->execute();
                    $bdRow = $stmtBd->get_result()->fetch_assoc();
                    $stmtBd->close();
                    $bdId = (int) ($bdRow['id'] ?? 0);
                }
                if ($bdId <= 0) {
                    @$conn->query('INSERT INTO bd_developers (user_id, is_bd, created_at) VALUES (' . (int) $createdBy . ', 1, NOW())');
                    $stmtBd = $conn->prepare('SELECT id FROM bd_developers WHERE is_bd = 1 AND user_id = ? LIMIT 1');
                    if ($stmtBd) {
                        $stmtBd->bind_param('i', $createdBy);
                        $stmtBd->execute();
                        $bdRow = $stmtBd->get_result()->fetch_assoc();
                        $stmtBd->close();
                        $bdId = (int) ($bdRow['id'] ?? 0);
                    }
                }
            }
            if ($bdId > 0 && $isBd) {
                $assign = $conn->prepare('INSERT INTO bd_agencies (bd_id, agency_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE bd_id = bd_id');
                if ($assign) {
                    $assign->bind_param('ii', $bdId, $newId);
                    $assign->execute();
                    $assign->close();
                }
            }
        } else {
            $linked = agency_link_to_bd($conn, $newId, $createdBy, $createdByRole, $bdId);
            if ($linked > 0) {
                $bdId = $linked;
            }
        }
        $bdVoice = isset($opts['bd_voice_id']) ? (int) $opts['bd_voice_id'] : 0;
        if ($bdVoice > 0) {
            $assign = $conn->prepare('INSERT INTO bd_voice_agency_agencies (bd_voice_agency_id, agency_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE assigned_at = assigned_at');
            if ($assign) {
                $assign->bind_param('ii', $bdVoice, $newId);
                $assign->execute();
                $assign->close();
            }
        }

        if (!function_exists('user_tag_assign') && is_file(__DIR__ . '/user_tag_helper.php')) {
            require_once __DIR__ . '/user_tag_helper.php';
        }
        if (function_exists('user_tag_assign')) {
            user_tag_assign($conn, $userId, 'Agency');
        }

        return [
            'ok' => true,
            'message' => 'Agency created successfully',
            'data' => [
                'id' => $newId,
                'user_id' => $userId,
                'agency_name' => $agencyName,
                'agency_code' => $agencyCode,
                'country' => $agencyCountry,
                'logo_url' => $logoUrl,
                'created_by_admin_id' => $createdBy,
                'created_by_role' => $createdByRole !== '' ? $createdByRole : null,
                'category' => trim((string) ($opts['category'] ?? '')),
            ],
        ];
    }
}

if (!function_exists('agency_approval_approve')) {
    /**
     * Owner (or admin panel) approves: create the agency and assign it under the original staff / BD.
     *
     * @return array{ok:bool,message:string,data:?array}
     */
    function agency_approval_approve(mysqli $conn, int $requestId, int $ownerUserId = 0, bool $asAdmin = false, bool $silent = false): array
    {
        agency_approval_ensure_schema($conn);
        $row = agency_approval_get_request($conn, $requestId);
        if (!$row) {
            return ['ok' => false, 'message' => 'Request not found', 'data' => null];
        }
        $postedOwner = $ownerUserId;
        $ownerUserId = (int) ($row['owner_user_id'] ?? 0);
        if (!$asAdmin && ($postedOwner <= 0 || $postedOwner !== $ownerUserId)) {
            return ['ok' => false, 'message' => 'Only the agency owner can approve this request', 'data' => null];
        }
        if (!agency_approval_status_is_open((string) ($row['status'] ?? ''))) {
            return ['ok' => false, 'message' => 'Request already ' . ($row['status'] ?? 'processed'), 'data' => agency_approval_format_row($row)];
        }
        if (agency_approval_has_agency($conn, $ownerUserId)) {
            $conn->query("UPDATE agency_creation_requests SET status = 'rejected', rejected_at = NOW(), updated_at = NOW() WHERE id = " . (int) $requestId);
            return ['ok' => false, 'message' => 'User already has an agency', 'data' => null];
        }

        $created = agency_insert_approved_row($conn, [
            'user_id' => $ownerUserId,
            'agency_name' => $row['agency_name'],
            'country' => $row['country'] ?? 'Global',
            'logo_url' => $row['logo_url'] ?? '',
            'created_by' => (int) ($row['created_by_admin_id'] ?? 0),
            'created_by_role' => (string) ($row['created_by_role'] ?? ''),
            'bd_id' => (int) ($row['pending_bd_id'] ?? 0),
            'bd_voice_id' => (int) ($row['pending_bd_voice_id'] ?? 0),
            'agency_code' => (string) ($row['agency_code'] ?? ''),
            'category' => (string) ($row['category'] ?? ''),
        ]);
        if (empty($created['ok']) || empty($created['data']['id'])) {
            return ['ok' => false, 'message' => $created['message'] ?? 'Failed to create agency', 'data' => null];
        }

        $agencyId = (int) $created['data']['id'];
        $up = $conn->prepare("UPDATE agency_creation_requests SET status = 'approved', agency_id = ?, approved_at = NOW(), updated_at = NOW() WHERE id = ?");
        if ($up) {
            $up->bind_param('ii', $agencyId, $requestId);
            $up->execute();
            $up->close();
        }

        $row['status'] = 'approved';
        $row['agency_id'] = $agencyId;
        $success = agency_approval_success_copy($row);
        $meta = agency_approval_shared_fields($row, 'agency_created', $success);
        $meta['notice_type'] = 'agency_created';
        $meta['agency_id'] = $agencyId;
        $meta['owner_user_id'] = $ownerUserId;
        $meta['status'] = 'approved';
        $meta['status_label'] = 'Approved';
        $meta['can_approve'] = false;
        $meta['can_reject'] = false;
        $meta['body'] = $success['content'];
        agency_approval_update_pending_notice($conn, $row, 'approved', $success['title'], $success['content'], $meta);
        if (!$silent) {
            agency_approval_notify($conn, $ownerUserId, 'agency_created', $success['title'], $success['content'], $meta);
        }

        if (function_exists('api_cache_bust_prefix')) {
            api_cache_bust_prefix('agency_get_all');
        }

        $roleLabel = agency_approval_role_label((string) ($row['created_by_role'] ?? ''));
        $category = agency_approval_category_label($row);
        $data = [
            'pending' => false,
            'id' => $agencyId,
            'agency_id' => $agencyId,
            'request_id' => $requestId,
            'agency_name' => (string) $row['agency_name'],
            'agency_code' => (string) ($created['data']['agency_code'] ?? $row['agency_code']),
            'owner_id' => agency_approval_owner_display_id($row),
            'user_id' => $ownerUserId,
            'created_by_role' => $roleLabel,
            'category' => $category,
            'status' => 'approved',
            'confirmation_title' => $success['title'],
            'confirmation_message' => $success['content'],
            'assistant_title' => $success['title'],
            'assistant_message' => $success['content'],
        ];

        return [
            'ok' => true,
            'message' => 'Agency created successfully',
            'data' => $data,
        ];
    }
}

if (!function_exists('agency_approval_reject')) {
    /**
     * Owner (or admin panel) rejects: request is cancelled. Agency is not created and is not assigned under anyone.
     *
     * @return array{ok:bool,message:string,data:?array}
     */
    function agency_approval_reject(mysqli $conn, int $requestId, int $ownerUserId = 0, bool $asAdmin = false, bool $silent = false): array
    {
        agency_approval_ensure_schema($conn);
        $row = agency_approval_get_request($conn, $requestId);
        if (!$row) {
            return ['ok' => false, 'message' => 'Request not found', 'data' => null];
        }
        $postedOwner = $ownerUserId;
        $ownerUserId = (int) ($row['owner_user_id'] ?? 0);
        if (!$asAdmin && ($postedOwner <= 0 || $postedOwner !== $ownerUserId)) {
            return ['ok' => false, 'message' => 'Only the agency owner can reject this request', 'data' => null];
        }
        if (!agency_approval_status_is_open((string) ($row['status'] ?? ''))) {
            return ['ok' => false, 'message' => 'Request already ' . ($row['status'] ?? 'processed'), 'data' => agency_approval_format_row($row)];
        }

        $up = $conn->prepare("UPDATE agency_creation_requests SET status = 'rejected', rejected_at = NOW(), updated_at = NOW() WHERE id = ?");
        if (!$up) {
            return ['ok' => false, 'message' => 'Failed to reject request', 'data' => null];
        }
        $up->bind_param('i', $requestId);
        $up->execute();
        $up->close();

        $row['status'] = 'rejected';
        $title = 'Agency Request Rejected';
        $content = $asAdmin
            ? ('Admin rejected the agency creation request for ' . (string) $row['agency_name'] . '. This agency was not created.')
            : ('You rejected the agency creation request for ' . (string) $row['agency_name']
                . '. This agency was not created and was not assigned under BD or Super Admin.');
        $meta = agency_approval_shared_fields($row, 'agency_approval_rejected', ['title' => $title, 'content' => $content]);
        $meta['notice_type'] = 'agency_approval_rejected';
        $meta['status'] = 'rejected';
        $meta['status_label'] = 'Rejected';
        $meta['can_approve'] = false;
        $meta['can_reject'] = false;
        $meta['body'] = $content;
        agency_approval_update_pending_notice($conn, $row, 'rejected', $title, $content, $meta);
        if (!$silent) {
            agency_approval_notify($conn, $ownerUserId, 'agency_approval_rejected', $title, $content, $meta);
        }

        return [
            'ok' => true,
            'message' => 'Agency request rejected. It will not be created or assigned under anyone.',
            'data' => agency_approval_format_row($row),
        ];
    }
}

if (!function_exists('agency_approval_list')) {
    /**
     * @return list<array<string,mixed>>
     */
    function agency_approval_list(mysqli $conn, string $status = 'pending', int $createdBy = 0, int $limit = 200): array
    {
        agency_approval_ensure_schema($conn);
        $limit = max(1, min(500, $limit));
        $sql = 'SELECT * FROM agency_creation_requests WHERE 1=1';
        $types = '';
        $params = [];
        if ($status === 'pending') {
            $sql .= " AND status IN ('pending','pending_admin','pending_owner')";
        } elseif (in_array($status, ['approved', 'rejected'], true)) {
            $sql .= ' AND status = ?';
            $types .= 's';
            $params[] = $status;
        }
        if ($createdBy > 0) {
            $sql .= ' AND created_by_admin_id = ?';
            $types .= 'i';
            $params[] = $createdBy;
        }
        $sql .= ' ORDER BY created_at DESC LIMIT ?';
        $types .= 'i';
        $params[] = $limit;
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $out = [];
        while ($row = $res->fetch_assoc()) {
            $out[] = agency_approval_format_row($row);
        }
        $stmt->close();
        return $out;
    }
}

if (!function_exists('agency_approval_hydrate_user_messages')) {
    /**
     * Inbox cards always show real agency name / code / owner id — never [Agency Name] placeholders.
     *
     * @param list<array<string,mixed>> $messages
     */
    function agency_approval_hydrate_user_messages(mysqli $conn, array &$messages): void
    {
        $ids = [];
        foreach ($messages as $msg) {
            $type = (string) ($msg['type'] ?? $msg['message']['message_type'] ?? '');
            if (strpos($type, 'agency_') !== 0) {
                continue;
            }
            $rid = (int) ($msg['metadata']['request_id'] ?? $msg['message']['metadata']['request_id'] ?? 0);
            if ($rid > 0) {
                $ids[$rid] = true;
            }
        }
        if ($ids === []) {
            return;
        }
        agency_approval_ensure_schema($conn);
        $in = implode(',', array_map('intval', array_keys($ids)));
        $res = @$conn->query("SELECT * FROM agency_creation_requests WHERE id IN ({$in})");
        if (!$res) {
            return;
        }
        $byId = [];
        while ($row = $res->fetch_assoc()) {
            $byId[(int) $row['id']] = $row;
        }
        foreach ($messages as &$msg) {
            $rid = (int) ($msg['metadata']['request_id'] ?? $msg['message']['metadata']['request_id'] ?? 0);
            if ($rid <= 0 || empty($byId[$rid])) {
                continue;
            }
            $row = $byId[$rid];
            $st = (string) ($row['status'] ?? 'pending');
            if ($st === 'approved') {
                $copy = agency_approval_success_copy($row);
            } elseif ($st === 'rejected') {
                $copy = [
                    'title' => 'Agency Request Rejected',
                    'content' => 'You rejected the agency creation request for ' . (string) $row['agency_name']
                        . '. This agency was not created and was not assigned under BD or Super Admin.',
                ];
            } else {
                $copy = agency_approval_pending_copy($row);
            }
            $open = agency_approval_status_is_open($st);
            $roleLabel = agency_approval_role_label((string) ($row['created_by_role'] ?? ''));
            $category = agency_approval_category_label($row);
            $patch = [
                'agency_name' => (string) ($row['agency_name'] ?? ''),
                'agency_code' => (string) ($row['agency_code'] ?? ''),
                'owner_id' => agency_approval_owner_display_id($row),
                'owner_user_id' => (int) ($row['owner_user_id'] ?? 0),
                'category' => $category,
                'created_by_role' => $roleLabel,
                'submitted_by_role' => $roleLabel,
                'status' => $open ? 'pending' : $st,
                'status_label' => $open ? 'Pending Approval' : ucfirst($st),
                'can_approve' => $open,
                'can_reject' => $open,
                'sender_name' => 'Super Assistant Manager',
                'title' => $copy['title'],
                'content' => $copy['content'],
                'body' => $copy['content'],
                'request_id' => $rid,
            ];
            $msg['metadata'] = array_merge($msg['metadata'] ?? [], $patch);
            $msg['sender_name'] = 'Super Assistant Manager';
            if (isset($msg['message']) && is_array($msg['message'])) {
                $msg['message']['title'] = $copy['title'];
                $msg['message']['content'] = $copy['content'];
                $msg['message']['metadata'] = array_merge($msg['message']['metadata'] ?? [], $patch);
                foreach ($patch as $k => $v) {
                    $msg['message'][$k] = $v;
                    $msg[$k] = $v;
                }
                $msg['message']['metadata_json'] = json_encode(
                    $msg['message']['metadata'],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                );
            } else {
                foreach ($patch as $k => $v) {
                    $msg[$k] = $v;
                }
            }
        }
        unset($msg);
    }
}
