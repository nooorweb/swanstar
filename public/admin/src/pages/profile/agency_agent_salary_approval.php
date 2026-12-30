<?php
/**
 * Admin — pre-payment Agent Salary Approval report.
 * Read-only: this page never credits wallets or records a payout.
 */
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/agency_agent_salary_approval_report_helper.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id'])) {
    header('Location: ' . BASE_URL . '../login/');
    exit;
}
if (!check_access('agency_country_salary')) {
    head();
    echo '<div class="alert alert-danger m-4"><i class="mdi mdi-lock"></i> Access denied.</div>';
    foot();
    exit;
}

function aasa_page_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function aasa_page_n($value, int $decimals = 2): string
{
    return number_format((float) $value, $decimals, '.', ',');
}

function aasa_page_m($value): string
{
    return '$' . number_format((float) $value, 2, '.', ',');
}

$period = aasa_normalize_period((string) ($_GET['period'] ?? ''));
$filterCountry = trim((string) ($_GET['country'] ?? ''));
$adminCountry = function_exists('admin_get_country') ? trim((string) admin_get_country()) : '';
$isSuperAdmin = function_exists('admin_is_super_admin') && admin_is_super_admin();
$lockedCountry = (!$isSuperAdmin && $adminCountry !== '' && strcasecmp($adminCountry, 'Global') !== 0)
    ? $adminCountry
    : '';
if ($lockedCountry !== '') {
    $filterCountry = $lockedCountry;
}

$reportError = '';
$report = null;
$countryOptions = [];
try {
    $report = aasa_report_data($conn, $period, $filterCountry);
    $countryOptions = aasa_country_options($conn);
} catch (Throwable $e) {
    $reportError = $e->getMessage();
}

$summary = is_array($report) ? $report['summary'] : [];
$bounds = is_array($report) ? $report['bounds'] : [];
$countries = is_array($report) ? $report['countries'] : [];
$rows = is_array($report) ? $report['rows'] : [];
$printParams = http_build_query(array_filter([
    'period' => $period,
    'country' => $filterCountry,
], static fn($value) => $value !== ''));
$printUrl = rtrim((string) BASE_URL, '/') . '/pages/profile/agency_agent_salary_approval_print.php'
    . ($printParams !== '' ? '?' . $printParams : '');

head();
?>
<style>
.aasa-wrap { max-width: 1500px; }
.aasa-hero { border: 1px solid #f6c453; border-left: 5px solid #f59e0b; border-radius: 12px; background: #fffaf0; padding: 18px 20px; }
.aasa-card { height: 100%; border: 1px solid #e5e7eb; border-radius: 10px; background: #fff; padding: 14px 16px; }
.aasa-label { color: #6b7280; font-size: 11px; font-weight: 700; letter-spacing: .045em; text-transform: uppercase; }
.aasa-value { color: #111827; font-size: 1.35rem; font-weight: 700; line-height: 1.25; overflow-wrap: anywhere; }
.aasa-note { color: #6b7280; font-size: 12px; }
.aasa-country td { background: #f8fafc; border-top: 2px solid #dbe3ec; font-weight: 700; }
.aasa-formula { border-radius: 8px; background: #eef6ff; color: #173b63; padding: 10px 12px; font-size: 13px; }
.aasa-readonly { display: inline-flex; align-items: center; gap: 6px; border-radius: 999px; background: #fee2e2; color: #991b1b; padding: 5px 10px; font-size: 12px; font-weight: 700; }
.aasa-table th { white-space: nowrap; }
.aasa-table td { vertical-align: middle; }
@media (max-width: 767px) {
  .aasa-actions { width: 100%; }
  .aasa-actions .btn { width: 100%; margin-top: 8px; }
}
</style>

<div class="aasa-wrap">
  <div class="aasa-hero mb-3">
    <div class="d-flex justify-content-between align-items-start flex-wrap">
      <div>
        <div class="aasa-readonly mb-2"><i class="mdi mdi-shield-check" aria-hidden="true"></i> PRE-PAYMENT · READ-ONLY</div>
        <h1 class="mb-1"><i class="mdi mdi-file-document-box-check text-warning" aria-hidden="true"></i> Agent Salary Approval Report</h1>
        <p class="mb-0 text-muted"><strong>Waiting Client Approval</strong> · Country-wise statement before any agent salary is paid.</p>
      </div>
      <div class="aasa-actions">
        <a class="btn btn-danger btn-lg" href="<?php echo aasa_page_h($printUrl); ?>" target="_blank" rel="noopener">
          <i class="mdi mdi-file-pdf-box" aria-hidden="true"></i> Download / Save Approval PDF
        </a>
      </div>
    </div>
    <div class="alert alert-warning mt-3 mb-0" role="status">
      <strong>No payment action exists on this page.</strong> Opening or printing this report does not credit diamond wallets, create payout records, or mark salaries as paid.
    </div>
  </div>

  <form method="get" class="card shadow-sm mb-3" aria-label="Approval report filters">
    <div class="card-body">
      <div class="form-row align-items-end">
        <div class="form-group col-md-4 mb-2">
          <label for="period"><strong>Salary month</strong></label>
          <input id="period" name="period" type="month" class="form-control" value="<?php echo aasa_page_h($period); ?>" required>
        </div>
        <div class="form-group col-md-4 mb-2">
          <label for="country"><strong>Country</strong></label>
          <select id="country" name="country" class="form-control" <?php echo $lockedCountry !== '' ? 'disabled' : ''; ?>>
            <?php if ($lockedCountry === ''): ?>
              <option value="">All countries</option>
            <?php endif; ?>
            <?php foreach ($countryOptions as $countryOption): ?>
              <option value="<?php echo aasa_page_h($countryOption); ?>" <?php echo strcasecmp($filterCountry, $countryOption) === 0 ? 'selected' : ''; ?>><?php echo aasa_page_h($countryOption); ?></option>
            <?php endforeach; ?>
            <?php if ($lockedCountry !== '' && !in_array($lockedCountry, $countryOptions, true)): ?>
              <option value="<?php echo aasa_page_h($lockedCountry); ?>" selected><?php echo aasa_page_h($lockedCountry); ?></option>
            <?php endif; ?>
          </select>
          <?php if ($lockedCountry !== ''): ?><input type="hidden" name="country" value="<?php echo aasa_page_h($lockedCountry); ?>"><?php endif; ?>
        </div>
        <div class="form-group col-md-4 mb-2">
          <button type="submit" class="btn btn-dark btn-block"><i class="mdi mdi-refresh" aria-hidden="true"></i> Generate Preview</button>
        </div>
      </div>
    </div>
  </form>

  <?php if ($reportError !== ''): ?>
    <div class="alert alert-danger"><strong>Report error:</strong> <?php echo aasa_page_h($reportError); ?></div>
  <?php else: ?>
    <div class="aasa-formula mb-3">
      <strong><?php echo aasa_page_h($bounds['label'] ?? $period); ?></strong> ·
      Agent salary = earned diamonds × $0.20 ÷ 1,000,000 ·
      Payable diamond wallet credit = remaining USD × 1,000,000 ÷ $0.60 ·
      UTC window <?php echo aasa_page_h($bounds['this_start'] ?? ''); ?> → <?php echo aasa_page_h($bounds['this_end'] ?? ''); ?>
    </div>

    <div class="row mb-3">
      <div class="col-lg-2 col-md-4 col-6 mb-2"><div class="aasa-card"><div class="aasa-label">Eligible Agencies</div><div class="aasa-value"><?php echo (int) ($summary['agency_count'] ?? 0); ?></div><div class="aasa-note"><?php echo (int) ($summary['country_count'] ?? 0); ?> countries</div></div></div>
      <div class="col-lg-2 col-md-4 col-6 mb-2"><div class="aasa-card"><div class="aasa-label">Members</div><div class="aasa-value"><?php echo (int) ($summary['member_count'] ?? 0); ?></div><div class="aasa-note">Agency owners + hosts</div></div></div>
      <div class="col-lg-2 col-md-4 col-6 mb-2"><div class="aasa-card"><div class="aasa-label">Earned Diamonds</div><div class="aasa-value"><?php echo aasa_page_n($summary['month_diamonds'] ?? 0, 0); ?></div><div class="aasa-note">Salary target</div></div></div>
      <div class="col-lg-2 col-md-4 col-6 mb-2"><div class="aasa-card"><div class="aasa-label">Calculated Agent $</div><div class="aasa-value text-primary"><?php echo aasa_page_m($summary['calculated_usd'] ?? 0); ?></div><div class="aasa-note">Before paid offset</div></div></div>
      <div class="col-lg-2 col-md-4 col-6 mb-2"><div class="aasa-card"><div class="aasa-label">Remaining Payable $</div><div class="aasa-value text-warning"><?php echo aasa_page_m($summary['remaining_usd'] ?? 0); ?></div><div class="aasa-note">Client approval amount</div></div></div>
      <div class="col-lg-2 col-md-4 col-6 mb-2"><div class="aasa-card"><div class="aasa-label">Payable Diamonds</div><div class="aasa-value text-success"><?php echo aasa_page_n($summary['payable_diamonds'] ?? 0); ?></div><div class="aasa-note">Diamond wallet</div></div></div>
    </div>

    <div class="card shadow-sm mb-3">
      <div class="card-header bg-white"><strong>Country summary</strong></div>
      <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
          <thead class="thead-light">
            <tr>
              <th>Country</th>
              <th class="text-right">Agencies</th>
              <th class="text-right">Members</th>
              <th class="text-right">Earned Diamonds</th>
              <th class="text-right">Calculated Agent $</th>
              <th class="text-right">Previously Paid $</th>
              <th class="text-right">Remaining $</th>
              <th class="text-right">Payable Diamonds</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($countries === []): ?>
              <tr><td colspan="8" class="text-center text-muted py-4">No eligible agencies for this report.</td></tr>
            <?php else: foreach ($countries as $countryData): ?>
              <tr>
                <td><strong><?php echo aasa_page_h($countryData['country']); ?></strong></td>
                <td class="text-right"><?php echo (int) $countryData['agency_count']; ?></td>
                <td class="text-right"><?php echo (int) $countryData['member_count']; ?></td>
                <td class="text-right"><?php echo aasa_page_n($countryData['month_diamonds'], 0); ?></td>
                <td class="text-right"><?php echo aasa_page_m($countryData['calculated_usd']); ?></td>
                <td class="text-right"><?php echo aasa_page_m($countryData['previously_paid_usd']); ?></td>
                <td class="text-right text-warning"><strong><?php echo aasa_page_m($countryData['remaining_usd']); ?></strong></td>
                <td class="text-right text-success"><strong><?php echo aasa_page_n($countryData['payable_diamonds']); ?></strong></td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="card shadow-sm mb-5">
      <div class="card-header bg-white d-flex justify-content-between align-items-center flex-wrap">
        <strong>Country-wise agency details</strong>
        <span class="text-muted small"><?php echo count($rows); ?> rows · preview only</span>
      </div>
      <div class="table-responsive">
        <table class="table table-sm table-hover mb-0 aasa-table">
          <thead class="table-dark">
            <tr>
              <th>#</th><th>Agency</th><th>Code</th><th>Country</th><th>Owner</th><th class="text-right">Members</th>
              <th class="text-right">Month Diamonds</th><th class="text-right">Agent $</th>
              <th class="text-right">Paid $</th><th class="text-right">Remaining $</th>
              <th class="text-right">Payable Diamonds</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($rows === []): ?>
              <tr><td colspan="11" class="text-center text-muted py-4">No eligible agencies for this report.</td></tr>
            <?php else: $rowNumber = 0; $lastCountry = null; foreach ($rows as $row): ?>
              <?php if ($lastCountry !== $row['country']): $lastCountry = $row['country']; ?>
                <tr class="aasa-country"><td colspan="11"><?php echo aasa_page_h($lastCountry); ?></td></tr>
              <?php endif; $rowNumber++; ?>
              <tr>
                <td><?php echo $rowNumber; ?></td>
                <td><strong><?php echo aasa_page_h($row['agency_name']); ?></strong><br><small class="text-muted">#<?php echo (int) $row['agency_id']; ?></small></td>
                <td><code><?php echo aasa_page_h($row['agency_code'] ?: '—'); ?></code></td>
                <td><?php echo aasa_page_h($row['country']); ?></td>
                <td><?php echo aasa_page_h($row['owner_name'] ?: '—'); ?><br><small class="text-muted">#<?php echo (int) $row['owner_id']; ?> · UID <?php echo aasa_page_h($row['owner_unique_id'] ?: '—'); ?></small></td>
                <td class="text-right"><?php echo (int) $row['member_count']; ?></td>
                <td class="text-right"><?php echo aasa_page_n($row['month_diamonds'], 0); ?></td>
                <td class="text-right"><?php echo aasa_page_m($row['calculated_usd']); ?></td>
                <td class="text-right"><?php echo aasa_page_m($row['previously_paid_usd']); ?></td>
                <td class="text-right"><strong><?php echo aasa_page_m($row['remaining_usd']); ?></strong></td>
                <td class="text-right text-success"><strong><?php echo aasa_page_n($row['payable_diamonds']); ?></strong></td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
</div>
<?php
foot();
