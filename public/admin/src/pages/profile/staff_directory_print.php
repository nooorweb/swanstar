<?php
/**
 * Staff Directory — Printable / Save-as-PDF View.
 * Swan Star Admin Dashboard.
 */

ob_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../staff_directory_helper.php';

if (ob_get_length()) {
    ob_end_clean();
} else {
    ob_end_clean();
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id']) || (int) $_SESSION['user_id'] <= 0) {
    header('Location: ../../../login/');
    exit;
}
if (!check_access('staff_directory')) {
    echo 'Access denied. You do not have permission to view or export the staff directory.';
    exit;
}

$adminCountry = function_exists('admin_get_country') ? trim((string) admin_get_country()) : '';
$isGod = function_exists('admin_is_super_admin') && admin_is_super_admin();
$lockedCountry = (!$isGod && $adminCountry !== '' && strcasecmp($adminCountry, 'Global') !== 0)
    ? $adminCountry
    : '';

$country = trim((string) ($_GET['country'] ?? 'Pakistan'));
if ($lockedCountry !== '') {
    $country = $lockedCountry;
}
$role = trim((string) ($_GET['role'] ?? 'all'));
$search = trim((string) ($_GET['search'] ?? ''));

$res = staff_directory_fetch($conn, [
    'country' => $country,
    'role' => $role,
    'search' => $search,
    'include_admin_panel' => true,
]);

$records = $res['staff'];
$summary = $res['summary'];
$totalCount = $res['total'];
$currentDate = date('Y-m-d');
$regionLabel = ($country === '' || strcasecmp($country, 'all') === 0 || strcasecmp($country, 'Global') === 0)
    ? 'All Regions'
    : htmlspecialchars($country);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Swan Star - <?php echo $regionLabel; ?> Staff Directory</title>
<style>
    @page {
        size: A4 portrait;
        margin: 12mm 12mm 15mm 12mm;
    }
    * {
        box-sizing: border-box;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    body {
        font-family: 'Segoe UI', -apple-system, BlinkMacSystemFont, Roboto, Helvetica, Arial, sans-serif;
        color: #1e293b;
        background: #fff;
        margin: 0;
        padding: 0;
        font-size: 11px;
        line-height: 1.4;
    }
    .print-actions {
        display: flex;
        justify-content: space-between;
        align-items: center;
        background: #0f172a;
        color: #fff;
        padding: 10px 18px;
        font-size: 13px;
        position: sticky;
        top: 0;
        z-index: 9999;
    }
    .print-actions button {
        border: none;
        padding: 6px 14px;
        border-radius: 4px;
        font-weight: 600;
        font-size: 12px;
        cursor: pointer;
    }
    .btn-print {
        background: #16898c;
        color: #fff;
    }
    .btn-print:hover {
        background: #11686a;
    }
    .btn-close-win {
        background: #475569;
        color: #fff;
        margin-left: 8px;
    }
    .doc-container {
        padding: 20px 24px;
        max-width: 1000px;
        margin: 0 auto;
    }
    .header {
        border-bottom: 2px solid #16898c;
        padding-bottom: 12px;
        margin-bottom: 14px;
        display: flex;
        justify-content: space-between;
        align-items: flex-end;
    }
    .title-area h1 {
        margin: 0;
        font-size: 20px;
        font-weight: 700;
        color: #16898c;
        letter-spacing: -0.3px;
    }
    .title-area p {
        margin: 3px 0 0 0;
        color: #64748b;
        font-size: 11px;
    }
    .meta-area {
        text-align: right;
        font-size: 10px;
        color: #64748b;
    }
    .meta-badge {
        display: inline-block;
        background: #e6f4f4;
        color: #16898c;
        padding: 3px 8px;
        border-radius: 4px;
        font-weight: 600;
        margin-top: 3px;
    }
    .summary-grid {
        display: flex;
        gap: 8px;
        margin-bottom: 14px;
    }
    .summary-card {
        flex: 1;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 6px;
        padding: 6px 10px;
        text-align: center;
    }
    .summary-card .num {
        font-size: 15px;
        font-weight: 700;
        color: #0f172a;
    }
    .summary-card .label {
        font-size: 9px;
        text-transform: uppercase;
        color: #64748b;
        font-weight: 600;
        letter-spacing: 0.5px;
    }
    table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 5px;
    }
    thead {
        display: table-header-group;
    }
    tr {
        page-break-inside: avoid;
    }
    th {
        background-color: #16898c;
        color: #ffffff;
        font-weight: 600;
        font-size: 11px;
        text-align: left;
        padding: 7px 10px;
        border-top: 1px solid #16898c;
        border-bottom: 1px solid #16898c;
        letter-spacing: 0.3px;
    }
    td {
        padding: 6px 10px;
        border-bottom: 1px solid #e2e8f0;
        font-size: 10.5px;
        vertical-align: middle;
    }
    tbody tr:nth-child(even) {
        background-color: #f8fafc;
    }
    .col-id {
        width: 14%;
        font-weight: 600;
        font-family: Consolas, monospace;
        color: #334155;
    }
    .col-name {
        width: 26%;
        font-weight: 500;
        color: #0f172a;
    }
    .col-role {
        width: 18%;
    }
    .col-creator-name {
        width: 27%;
        color: #334155;
    }
    .col-creator-id {
        width: 15%;
        font-family: Consolas, monospace;
        font-weight: 600;
        color: #475569;
    }
    .badge {
        display: inline-block;
        padding: 2px 7px;
        border-radius: 4px;
        font-size: 9.5px;
        font-weight: 600;
    }
    .badge-manager { background: #ede9fe; color: #6d28d9; }
    .badge-assistant-manager { background: #e0f2fe; color: #0369a1; }
    .badge-super-admin { background: #fef3c7; color: #b45309; }
    .badge-admin { background: #ccfbf1; color: #0f766e; }
    .badge-bd { background: #f1f5f9; color: #334155; }
    .badge-sub-admin { background: #fee2e2; color: #b91c1c; }
    .badge-secondary { background: #e2e8f0; color: #475569; }
    .uid-tag {
        display: block;
        font-size: 8.5px;
        color: #94a3b8;
        font-family: Consolas, monospace;
    }
    .footer-note {
        margin-top: 15px;
        font-size: 9.5px;
        color: #94a3b8;
        text-align: right;
    }
    @media print {
        .print-actions {
            display: none !important;
        }
        .doc-container {
            padding: 0 !important;
            max-width: 100% !important;
        }
    }
</style>
</head>
<body>

<div class="print-actions">
    <div>
        <strong>Swan Star Staff Directory</strong> &bull; Region: <?php echo $regionLabel; ?> &bull; Total: <?php echo number_format($totalCount); ?> staff
    </div>
    <div>
        <button type="button" class="btn-print" onclick="window.print()">🖨️ Print / Save as PDF</button>
        <button type="button" class="btn-close-win" onclick="window.close()">✕ Close</button>
    </div>
</div>

<div class="doc-container">
    <div class="header">
        <div class="title-area">
            <h1>Swan Star — Staff Directory</h1>
            <p>Official Roster &bull; Region: <?php echo $regionLabel; ?><?php if ($role !== '' && strcasecmp($role, 'all') !== 0): ?> &bull; Role: <?php echo htmlspecialchars($role); ?><?php endif; ?></p>
        </div>
        <div class="meta-area">
            <div>Generated: <?php echo htmlspecialchars($currentDate); ?></div>
            <div class="meta-badge">Total Staff: <?php echo number_format($totalCount); ?></div>
        </div>
    </div>

    <div class="summary-grid">
        <div class="summary-card">
            <div class="num"><?php echo (int) $summary['manager']; ?></div>
            <div class="label">Managers</div>
        </div>
        <div class="summary-card">
            <div class="num"><?php echo (int) $summary['assistant_manager']; ?></div>
            <div class="label">Asst Managers</div>
        </div>
        <div class="summary-card">
            <div class="num"><?php echo (int) $summary['super_admin']; ?></div>
            <div class="label">Super Admins</div>
        </div>
        <div class="summary-card">
            <div class="num"><?php echo (int) $summary['admin']; ?></div>
            <div class="label">Admins</div>
        </div>
        <div class="summary-card">
            <div class="num"><?php echo (int) $summary['bd']; ?></div>
            <div class="label">BD Team</div>
        </div>
        <div class="summary-card">
            <div class="num"><?php echo (int) $summary['admin_panel']; ?></div>
            <div class="label">Admin Panel</div>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th class="col-id">ID</th>
                <th class="col-name">Name</th>
                <th class="col-role">Role</th>
                <th class="col-creator-name">Created By Name</th>
                <th class="col-creator-id">Created By ID</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($records)): ?>
            <tr>
                <td colspan="5" style="text-align:center; padding: 20px; color: #64748b;">No staff records found matching the criteria.</td>
            </tr>
            <?php else: ?>
                <?php foreach ($records as $r): ?>
                <tr>
                    <td class="col-id">
                        <?php echo htmlspecialchars($r['id']); ?>
                        <?php if (!empty($r['unique_id'])): ?>
                            <span class="uid-tag">UID: <?php echo htmlspecialchars($r['unique_id']); ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="col-name"><?php echo htmlspecialchars($r['name']); ?></td>
                    <td class="col-role">
                        <span class="badge <?php echo htmlspecialchars(staff_directory_role_badge_class($r['role_key'])); ?>">
                            <?php echo htmlspecialchars($r['role']); ?>
                        </span>
                    </td>
                    <td class="col-creator-name"><?php echo htmlspecialchars($r['creator_name']); ?></td>
                    <td class="col-creator-id"><?php echo htmlspecialchars($r['creator_id']); ?></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="footer-note">
        Confidential &bull; Swan Star Platform Administration &bull; Auto-generated Staff Roster &bull; Total: <?php echo number_format($totalCount); ?>
    </div>
</div>

<script>
window.addEventListener('load', function() {
    setTimeout(function() {
        window.print();
    }, 450);
});
</script>
</body>
</html>
