<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();

$hasAccess = check_access('user_coin_report'); // Using same permission as coin report
?>

<style>
.summary-card { border-radius: 10px; padding: 20px; text-align: center; color: white; margin-bottom: 20px; }
.bg-gold { background: #ffc107; color: #000; }
.bg-diamond { background: #0dcaf0; }
.bg-spent { background: #dc3545; }
.bg-seller { background: #198754; }
.bg-admin { background: #6f42c1; }
</style>

<div class="row">
    <div class="col-12">
        <h2 class="mb-4"><i class="mdi mdi-finance"></i> User Simple Coin Summary</h2>
    </div>
</div>

<?php if (!$hasAccess): ?>
    <div class="alert alert-danger">You do not have permission to view this page.</div>
<?php else: ?>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label"><strong>User ID</strong></label>
                <input type="number" class="form-control" id="summaryUserId" placeholder="e.g. 1234">
            </div>
            <div class="col-md-3">
                <label class="form-label">From Date (Optional)</label>
                <input type="date" class="form-control" id="summaryFrom">
            </div>
            <div class="col-md-3">
                <label class="form-label">To Date (Optional)</label>
                <input type="date" class="form-control" id="summaryTo">
            </div>
            <div class="col-md-3">
                <button class="btn btn-primary w-100" id="loadSummaryBtn">
                    <i class="mdi mdi-magnify"></i> Get Summary
                </button>
            </div>
        </div>
        <div id="summaryLoading" class="mt-3 text-primary" style="display:none;"><i class="mdi mdi-loading mdi-spin"></i> Loading...</div>
        <div id="summaryError" class="alert alert-danger mt-3" style="display:none;"></div>
    </div>
</div>

<div id="summaryResult" style="display:none;">
    
    <h4 class="mb-3">Current Balance</h4>
    <div class="row">
        <div class="col-md-6">
            <div class="summary-card bg-gold">
                <h5>Current Gold</h5>
                <h3 id="curGold">0.00</h3>
            </div>
        </div>
        <div class="col-md-6">
            <div class="summary-card bg-diamond">
                <h5>Current Diamond</h5>
                <h3 id="curDiamond">0.00</h3>
            </div>
        </div>
    </div>

    <hr>
    
    <div class="row mt-4">
        <!-- Where Coins are Used -->
        <div class="col-md-6">
            <div class="card shadow-sm h-100 border-danger">
                <div class="card-header bg-danger text-white">
                    <h5 class="mb-0"><i class="mdi mdi-arrow-up-bold"></i> Where Coins are Used (Gold Spent)</h5>
                </div>
                <div class="card-body">
                    <table class="table">
                        <tbody>
                            <tr>
                                <td>Gifts Sent</td>
                                <td><strong id="usedGifts">0.00</strong></td>
                            </tr>
                            <tr>
                                <td>Games Played</td>
                                <td><strong id="usedGames">0.00</strong></td>
                            </tr>
                            <tr>
                                <td>Lucky Spins</td>
                                <td><strong id="usedLucky">0.00</strong></td>
                            </tr>
                            <tr>
                                <td>Transfers to Users</td>
                                <td><strong id="usedTransfers">0.00</strong></td>
                            </tr>
                            <tr class="table-danger">
                                <td><strong>Total Used</strong></td>
                                <td><strong id="totalUsed" class="text-danger fs-5">0.00</strong></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- How Many Coins Added -->
        <div class="col-md-6">
            <div class="card shadow-sm h-100 border-success">
                <div class="card-header bg-success text-white">
                    <h5 class="mb-0"><i class="mdi mdi-arrow-down-bold"></i> Coins Added (Gold & Diamond)</h5>
                </div>
                <div class="card-body">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Source</th>
                                <th>Gold Added</th>
                                <th>Diamond Added</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><strong>Added by Coin Seller</strong></td>
                                <td><strong id="sellerGold" class="text-warning">0.00</strong></td>
                                <td><strong id="sellerDiamond" class="text-info">0.00</strong></td>
                            </tr>
                            <tr>
                                <td><strong>Added by Admin</strong></td>
                                <td><strong id="adminGold" class="text-warning">0.00</strong></td>
                                <td><strong id="adminDiamond" class="text-info">0.00</strong></td>
                            </tr>
                            <tr class="table-success">
                                <td><strong>Total Added</strong></td>
                                <td><strong id="totalAddedGold" class="text-success fs-5">0.00</strong></td>
                                <td><strong id="totalAddedDiamond" class="text-info fs-5">0.00</strong></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

</div>

<script>
const API_BASE = (window.ADMIN_APP_CONFIG && window.ADMIN_APP_CONFIG.apiBaseUrl)
    ? window.ADMIN_APP_CONFIG.apiBaseUrl
    : window.location.origin;

document.getElementById('loadSummaryBtn').addEventListener('click', function() {
    const userId = document.getElementById('summaryUserId').value;
    if (!userId) return alert('Please enter User ID');
    
    const fromDate = document.getElementById('summaryFrom').value;
    const toDate = document.getElementById('summaryTo').value;

    document.getElementById('summaryError').style.display = 'none';
    document.getElementById('summaryResult').style.display = 'none';
    document.getElementById('summaryLoading').style.display = 'block';

    let url = API_BASE + '/admin_user_simple_coin_summary_api.php?user_id=' + userId;
    if (fromDate) url += '&from_date=' + fromDate;
    if (toDate) url += '&to_date=' + toDate;

    fetch(url)
        .then(res => res.json())
        .then(res => {
            document.getElementById('summaryLoading').style.display = 'none';
            if (res.status === 'error') {
                document.getElementById('summaryError').textContent = res.message;
                document.getElementById('summaryError').style.display = 'block';
                return;
            }
            
            const data = res.data;
            const fmt = n => parseFloat(n || 0).toLocaleString(undefined, {minimumFractionDigits: 2});

            document.getElementById('curGold').textContent = fmt(data.current_balance.gold);
            document.getElementById('curDiamond').textContent = fmt(data.current_balance.diamond);

            document.getElementById('usedGifts').textContent = fmt(data.used_coins_gold.gifts);
            document.getElementById('usedGames').textContent = fmt(data.used_coins_gold.games);
            document.getElementById('usedLucky').textContent = fmt(data.used_coins_gold.lucky_spins);
            document.getElementById('usedTransfers').textContent = fmt(data.used_coins_gold.transfers_to_users);
            document.getElementById('totalUsed').textContent = fmt(data.used_coins_gold.total_used_gold);

            document.getElementById('sellerGold').textContent = fmt(data.added_coins.by_coin_seller.gold);
            document.getElementById('sellerDiamond').textContent = fmt(data.added_coins.by_coin_seller.diamond);
            
            document.getElementById('adminGold').textContent = fmt(data.added_coins.by_admin.gold);
            document.getElementById('adminDiamond').textContent = fmt(data.added_coins.by_admin.diamond);

            const tAddedG = parseFloat(data.added_coins.by_coin_seller.gold) + parseFloat(data.added_coins.by_admin.gold);
            const tAddedD = parseFloat(data.added_coins.by_coin_seller.diamond) + parseFloat(data.added_coins.by_admin.diamond);
            document.getElementById('totalAddedGold').textContent = fmt(tAddedG);
            document.getElementById('totalAddedDiamond').textContent = fmt(tAddedD);

            document.getElementById('summaryResult').style.display = 'block';
        })
        .catch(err => {
            document.getElementById('summaryLoading').style.display = 'none';
            document.getElementById('summaryError').textContent = 'Network error: ' + err;
            document.getElementById('summaryError').style.display = 'block';
        });
});
</script>

<?php endif; ?>

<?php foot(); ?>
