<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../withdrawal_seller_credit_helper.php';
require_once __DIR__ . '/../../../../coin_seller_helpers.php';

head();

$hasWithdrawAccess = check_access('withdraw_main');
$currentAdminId = (int) ($_SESSION['user_id'] ?? 0);

$wdSettingsMsg = '';
$wdSettingsType = 'success';
if ($hasWithdrawAccess && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_withdrawal_settings'])) {
    $officialOn = isset($_POST['withdrawal_official_enabled']);
    $sellerOn = isset($_POST['withdrawal_coin_seller_enabled']);
    $saved = withdrawal_save_admin_settings(
        (float) ($_POST['withdrawal_min_amount'] ?? 0),
        (float) ($_POST['withdrawal_seller_percent'] ?? 0),
        $conn,
        $officialOn,
        $sellerOn
    );

    if (isset($_POST['usdt_fee_percent']) && is_numeric($_POST['usdt_fee_percent'])) {
        $newUsdtFee = max(0.0, min(100.0, (float)$_POST['usdt_fee_percent']));
        @$conn->query("UPDATE payment_methods SET fee_percent = {$newUsdtFee} WHERE id = 12 OR UPPER(name) = 'USDT'");
    }

    if (isset($_POST['seller_exchange_fee_per_800k']) && is_numeric($_POST['seller_exchange_fee_per_800k'])) {
        $fee800k = max(0.0, (float)$_POST['seller_exchange_fee_per_800k']);
        if (function_exists('withdrawal_setting_set')) {
            withdrawal_setting_set('seller_exchange_fee_per_800k', (string)(int)$fee800k, $conn);
        }
    }

    $wdSettingsMsg = (string) ($saved['message'] ?? '');
    if (!empty($saved['ok'])) {
        $wdSettingsMsg = 'Withdrawal settings updated successfully!';
        $wdSettingsType = 'success';
    } else {
        $wdSettingsType = 'danger';
    }
}
$wdMin = $hasWithdrawAccess ? withdrawal_configured_min_amount($conn) : 50000000;
$wdPct = $hasWithdrawAccess ? withdrawal_configured_seller_percent($conn) : 60;
$wdOfficialOn = $hasWithdrawAccess ? withdrawal_official_enabled($conn) : true;
$wdSellerOn = $hasWithdrawAccess ? withdrawal_coin_seller_enabled($conn) : true;
$sellerExFee800k = $hasWithdrawAccess ? (function_exists('coin_seller_configured_exchange_fee_per_800k') ? coin_seller_configured_exchange_fee_per_800k($conn) : 175000.0) : 175000.0;

$usdtFeePercent = 3.0;
$usdtRow = @$conn->query("SELECT fee_percent FROM payment_methods WHERE id = 12 OR UPPER(name) = 'USDT' LIMIT 1");
if ($usdtRow && $usdtRow->num_rows > 0) {
    $usdtFeePercent = (float)($usdtRow->fetch_assoc()['fee_percent'] ?? 3.0);
}
?>

<?php if (!$hasWithdrawAccess): ?>
<div class="alert alert-danger"><i class="mdi mdi-lock"></i> You do not have permission to access Withdrawal Management.</div>
<?php else: ?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h2 class="text-dark fw-bold mb-0">Withdrawal Settings</h2>
        <small class="text-muted">Manage channels, split rates, fee rules, and minimum limits</small>
    </div>
    <a href="<?php echo htmlspecialchars(BASE_URL . 'pages/profile/user_withdrawal_requests.php'); ?>" class="btn btn-dark btn-sm">
        <i class="mdi mdi-cash-multiple me-1"></i> User Withdrawal Requests
    </a>
</div>

<?php if ($wdSettingsMsg !== ''): ?>
<div class="alert alert-<?php echo htmlspecialchars($wdSettingsType); ?> alert-dismissible fade show mb-4" role="alert">
    <?php echo htmlspecialchars($wdSettingsMsg); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<form method="POST" novalidate>
    <input type="hidden" name="save_withdrawal_settings" value="1">

    <!-- ========================================================= -->
    <!-- CATEGORY 1: OFFICIAL WITHDRAWAL SETTINGS                  -->
    <!-- ========================================================= -->
    <div class="card shadow-sm border mb-4">
        <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
            <div>
                <h5 class="mb-0 text-dark fw-bold"><i class="mdi mdi-bank me-2 text-primary"></i>Official Withdrawal Settings</h5>
                <small class="text-muted">Direct company payouts (JazzCash, Bank Transfer, USDT Crypto)</small>
            </div>
            <span class="badge bg-light text-dark border">Official Channel</span>
        </div>
        <div class="card-body p-4">
            <div class="row g-4">
                <!-- Setting 1.1: Official Gateway Status -->
                <div class="col-md-6">
                    <div class="border rounded p-3 h-100 bg-light bg-opacity-25">
                        <h6 class="text-dark fw-bold mb-1"><i class="mdi mdi-power me-1 text-primary"></i>Official Withdraw Channel (ON / OFF)</h6>
                        <small class="text-muted d-block mb-3">Enable or disable official withdrawals in Host Center.</small>
                        <div class="form-check form-switch p-0 ms-4">
                            <input class="form-check-input" type="checkbox" role="switch" id="withdrawal_official_enabled"
                                   name="withdrawal_official_enabled" value="1" <?php echo $wdOfficialOn ? 'checked' : ''; ?> style="width: 2.5rem; height: 1.25rem;">
                            <label class="form-check-label fw-semibold ms-2" for="withdrawal_official_enabled">
                                <?php echo $wdOfficialOn ? '<span class="text-success fw-bold">ONLINE (Enabled)</span>' : '<span class="text-secondary fw-bold">OFFLINE (Disabled)</span>'; ?>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Setting 1.2: USDT Crypto Processing Fee -->
                <div class="col-md-6">
                    <div class="border rounded p-3 h-100 bg-light bg-opacity-25">
                        <h6 class="text-dark fw-bold mb-1"><i class="mdi mdi-currency-usd me-1 text-primary"></i>USDT Company Fee (%)</h6>
                        <small class="text-muted d-block mb-2">Percentage deducted on USDT cryptocurrency withdrawals.</small>
                        <div class="input-group">
                            <input type="number" class="form-control" name="usdt_fee_percent" id="usdt_fee_percent"
                                   min="0" max="100" step="any" required
                                   value="<?php echo htmlspecialchars((string) $usdtFeePercent); ?>">
                            <span class="input-group-text">%</span>
                        </div>
                        <small class="text-muted d-block mt-2">
                            e.g. 3 = 3% fee (100 USDT &rarr; 3 USDT fee, 97 USDT host payout).
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================================= -->
    <!-- CATEGORY 2: COINS SELLER WITHDRAWAL SETTINGS              -->
    <!-- ========================================================= -->
    <div class="card shadow-sm border mb-4">
        <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
            <div>
                <h5 class="mb-0 text-dark fw-bold"><i class="mdi mdi-account-cash me-2 text-success"></i>Coins Seller Withdrawal Settings</h5>
                <small class="text-muted">Super, Global, and Merchant coins seller network & exchange pool</small>
            </div>
            <span class="badge bg-light text-dark border">Seller Network</span>
        </div>
        <div class="card-body p-4">
            <div class="row g-4">
                <!-- Setting 2.1: Coins Seller Channel Status -->
                <div class="col-md-4">
                    <div class="border rounded p-3 h-100 bg-light bg-opacity-25">
                        <h6 class="text-dark fw-bold mb-1"><i class="mdi mdi-power me-1 text-success"></i>Coins Seller Channel (ON / OFF)</h6>
                        <small class="text-muted d-block mb-3">Enable or disable withdrawals through coin sellers.</small>
                        <div class="form-check form-switch p-0 ms-4">
                            <input class="form-check-input" type="checkbox" role="switch" id="withdrawal_coin_seller_enabled"
                                   name="withdrawal_coin_seller_enabled" value="1" <?php echo $wdSellerOn ? 'checked' : ''; ?> style="width: 2.5rem; height: 1.25rem;">
                            <label class="form-check-label fw-semibold ms-2" for="withdrawal_coin_seller_enabled">
                                <?php echo $wdSellerOn ? '<span class="text-success fw-bold">ONLINE (Enabled)</span>' : '<span class="text-secondary fw-bold">OFFLINE (Disabled)</span>'; ?>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Setting 2.2: Host to Seller Split Multiplier -->
                <div class="col-md-4">
                    <div class="border rounded p-3 h-100 bg-light bg-opacity-25">
                        <h6 class="text-dark fw-bold mb-1"><i class="mdi mdi-swap-horizontal me-1 text-success"></i>Host &rarr; Seller Split (%)</h6>
                        <small class="text-muted d-block mb-2">Ratio credited to seller on approving withdrawal (60% standard).</small>
                        <div class="input-group">
                            <input type="number" class="form-control" name="withdrawal_seller_percent" id="withdrawal_seller_percent"
                                   min="1" max="100000" step="any" required
                                   value="<?php echo htmlspecialchars((string) (int) $wdPct); ?>">
                            <span class="input-group-text">%</span>
                        </div>
                        <small class="text-muted d-block mt-2">
                            800k &rarr; <?php echo number_format(800000 * ($wdPct / 100)); ?> coins | 1M &rarr; <?php echo number_format(1000000 * ($wdPct / 100)); ?> coins
                        </small>
                    </div>
                </div>

                <!-- Setting 2.3: Seller Coin Exchange Fee -->
                <div class="col-md-4">
                    <div class="border rounded p-3 h-100 bg-light bg-opacity-25">
                        <h6 class="text-dark fw-bold mb-1"><i class="mdi mdi-cash-refund me-1 text-success"></i>Seller Exchange Fee (per 800k)</h6>
                        <small class="text-muted d-block mb-2">Deducted when seller exchanges pending pool into wallet.</small>
                        <div class="input-group">
                            <input type="number" class="form-control" name="seller_exchange_fee_per_800k" id="seller_exchange_fee_per_800k"
                                   min="0" step="any" required
                                   value="<?php echo htmlspecialchars((string) (int) $sellerExFee800k); ?>">
                            <span class="input-group-text">coins</span>
                        </div>
                        <small class="text-muted d-block mt-2" id="seller_fee_preview">
                            Rate: <strong id="prev_rate" class="text-success"><?php echo round(($sellerExFee800k / 800000) * 100, 3); ?></strong>% 
                            (800k &rarr; <span id="prev_800k" class="fw-semibold"><?php echo number_format($sellerExFee800k); ?></span> fee | 
                            1M &rarr; <span id="prev_1m" class="fw-semibold"><?php echo number_format(1000000 * ($sellerExFee800k / 800000)); ?></span> fee)
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================================= -->
    <!-- CATEGORY 3: GENERAL PLATFORM WITHDRAWAL LIMITS            -->
    <!-- ========================================================= -->
    <div class="card shadow-sm border mb-4">
        <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
            <div>
                <h5 class="mb-0 text-dark fw-bold"><i class="mdi mdi-tune me-2 text-dark"></i>General Platform Withdrawal Limits</h5>
                <small class="text-muted">Universal withdrawal limits across all withdrawal channels</small>
            </div>
            <span class="badge bg-light text-dark border">Universal</span>
        </div>
        <div class="card-body p-4">
            <div class="row g-4">
                <!-- Setting 3.1: Minimum Withdrawal Amount -->
                <div class="col-md-6">
                    <div class="border rounded p-3 h-100 bg-light bg-opacity-25">
                        <h6 class="text-dark fw-bold mb-1"><i class="mdi mdi-arrow-down-bold-circle me-1 text-dark"></i>Minimum Withdrawal Amount (Diamonds)</h6>
                        <small class="text-muted d-block mb-2">Minimum diamond balance required to initiate a withdrawal request.</small>
                        <div class="input-group">
                            <input type="number" class="form-control" name="withdrawal_min_amount" id="withdrawal_min_amount"
                                   min="1" step="any" required
                                   value="<?php echo htmlspecialchars((string) (int) $wdMin); ?>">
                            <span class="input-group-text">diamonds</span>
                        </div>
                        <small class="text-muted d-block mt-2">
                            Platform minimum is 50,000,000 diamonds ($30). Agent / coin-seller minimum is 1,000,000 diamonds ($0.60).
                        </small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================================= -->
    <!-- ACTION / SAVE CARD                                        -->
    <!-- ========================================================= -->
    <div class="card shadow-sm border mb-4">
        <div class="card-body p-3 d-flex justify-content-between align-items-center">
            <span class="text-muted small">
                <i class="mdi mdi-information-outline me-1"></i> Changes will take effect globally across all client apps immediately upon saving.
            </span>
            <button type="submit" class="btn btn-success px-4 py-2 fw-bold">
                <i class="mdi mdi-content-save me-1"></i> Save Settings
            </button>
        </div>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const feeInput = document.getElementById('seller_exchange_fee_per_800k');
    const rateEl = document.getElementById('prev_rate');
    const el800k = document.getElementById('prev_800k');
    const el1m = document.getElementById('prev_1m');
    if (feeInput && rateEl && el800k && el1m) {
        feeInput.addEventListener('input', function() {
            const fee = parseFloat(this.value) || 0;
            const rate = (fee / 800000) * 100;
            const fee1m = Math.round(1000000 * (fee / 800000));
            rateEl.textContent = rate.toFixed(3);
            el800k.textContent = Math.round(fee).toLocaleString();
            el1m.textContent = fee1m.toLocaleString();
        });
    }
});
</script>

<?php endif; ?>

<?php foot(); ?>
