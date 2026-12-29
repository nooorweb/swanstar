<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();

$hasAccess = check_access('user_coin_report');
?>

<style>
.ucr-stat { border-radius: 10px; padding: 16px; margin-bottom: 12px; }
.ucr-stat h3 { margin: 0; font-size: 1.4rem; }
.ucr-stat small { opacity: .85; }
.ucr-table-wrap { max-height: 420px; overflow: auto; }
.ucr-badge-in { background: #198754; }
.ucr-badge-out { background: #dc3545; }
.ucr-badge-win { background: #0d6efd; }
.ucr-badge-loss { background: #6c757d; }
.ucr-badge-restore { background: #fd7e14; }
.nav-tabs .nav-link { font-weight: 600; }
#ucrLoading { display: none; }
#ucrPdfActions { display: none; }
</style>

<h1 class="mb-3"><i class="mdi mdi-chart-box-outline"></i> User Coin Report</h1>
<p class="text-muted mb-4">User ID / unique ID daalo. Neeche har tab ka matlab:
<strong>Gifts/Diamonds</strong> = gift bheji/mili;
<strong>Timeline</strong> = sab kuch time order me;
<strong>Coins IN</strong> = gold/diamond aaye (merchant, receive send-coins, etc);
<strong>Coins OUT</strong> = gold gaya — yahan <em>Send Coins</em> (user_to_user) history bhi hai;
<strong>Lucky Gift</strong> = lucky spins;
<strong>Game</strong> = game win/bet (SUD, HivePlay, LeaderCC, WaveGames, Fahswe) and game-issue <em>RESTORE</em> (orphan refund);
<strong>Merchant</strong> = merchant transfer;
<strong>Recharge</strong> = USDT proofs;
<strong>Admin Adjust</strong> = panel se add/deduct.
</p>

<?php if (!$hasAccess): ?>
    <div class="alert alert-danger"><i class="mdi mdi-lock"></i> You do not have permission for User Coin Report.</div>
<?php else: ?>

<div class="card shadow-sm mb-4">
    <div class="card-header bg-dark text-white">
        <h5 class="mb-0"><i class="mdi mdi-account-search"></i> Find User</h5>
    </div>
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label"><strong>User ID / Unique ID</strong></label>
                <input type="text" class="form-control" id="ucrUserId" placeholder="e.g. 80057608">
            </div>
            <div class="col-md-2">
                <label class="form-label">From date</label>
                <input type="date" class="form-control" id="ucrFrom">
            </div>
            <div class="col-md-2">
                <label class="form-label">To date</label>
                <input type="date" class="form-control" id="ucrTo">
            </div>
            <div class="col-md-2">
                <label class="form-label">Limit</label>
                <select class="form-control" id="ucrLimit">
                    <option value="200">200</option>
                    <option value="500" selected>500</option>
                    <option value="1000">1000</option>
                    <option value="2000">2000</option>
                </select>
            </div>
            <div class="col-md-3">
                <button class="btn btn-primary w-100" id="ucrLoadBtn">
                    <i class="mdi mdi-magnify"></i> Load Report
                </button>
            </div>
        </div>
        <div id="ucrLoading" class="mt-3 text-primary"><i class="mdi mdi-loading mdi-spin"></i> Loading...</div>
        <div id="ucrError" class="alert alert-danger mt-3" style="display:none;"></div>
    </div>
</div>

<div id="ucrResult" style="display:none;">
    <div id="ucrPdfActions" class="d-flex flex-wrap gap-2 mb-3">
        <button type="button" class="btn btn-danger btn-sm" id="ucrPdfFullBtn">
            <i class="mdi mdi-file-pdf-box"></i> Download Full Report PDF
        </button>
        <button type="button" class="btn btn-outline-danger btn-sm" id="ucrPdfHistBtn">
            <i class="mdi mdi-history"></i> Download History PDF
        </button>
    </div>
    <div class="card shadow-sm mb-3">
        <div class="card-body" id="ucrUserCard"></div>
    </div>

    <div class="row" id="ucrSummary"></div>

    <div class="card shadow-sm mt-3">
        <div class="card-header">
            <ul class="nav nav-tabs card-header-tabs" role="tablist">
                <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabGifts" type="button">Gifts / Diamonds</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabTimeline" type="button">Timeline</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabCoinIn" type="button">Coins IN</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabCoinOut" type="button">Coins OUT</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabLucky" type="button">Lucky Gift</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabGame" type="button">Game Win/Out</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabMerchant" type="button">Merchant</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabRecharge" type="button">Recharge</button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabAdmin" type="button">Admin Adjust</button></li>
            </ul>
        </div>
        <div class="card-body tab-content">
            <div class="tab-pane fade show active" id="tabGifts"><div class="ucr-table-wrap" id="tblGifts"></div></div>
            <div class="tab-pane fade" id="tabTimeline"><div class="ucr-table-wrap" id="tblTimeline"></div></div>
            <div class="tab-pane fade" id="tabCoinIn"><div class="ucr-table-wrap" id="tblCoinIn"></div></div>
            <div class="tab-pane fade" id="tabCoinOut"><div class="ucr-table-wrap" id="tblCoinOut"></div></div>
            <div class="tab-pane fade" id="tabLucky"><div class="ucr-table-wrap" id="tblLucky"></div></div>
            <div class="tab-pane fade" id="tabGame"><div class="ucr-table-wrap" id="tblGame"></div></div>
            <div class="tab-pane fade" id="tabMerchant"><div class="ucr-table-wrap" id="tblMerchant"></div></div>
            <div class="tab-pane fade" id="tabRecharge"><div class="ucr-table-wrap" id="tblRecharge"></div></div>
            <div class="tab-pane fade" id="tabAdmin"><div class="ucr-table-wrap" id="tblAdmin"></div></div>
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.8.2/jspdf.plugin.autotable.min.js"></script>
<script>
(function () {
    const API_BASE = (window.ADMIN_APP_CONFIG && window.ADMIN_APP_CONFIG.apiBaseUrl)
        ? window.ADMIN_APP_CONFIG.apiBaseUrl
        : window.location.origin;
    let ucrLastData = null;

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }
    function num(n) {
        const v = parseFloat(n || 0);
        return isNaN(v) ? '0.00' : v.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function person(p) {
        if (!p) return '-';
        const uid = p.unique_user_id || p.user_id || '';
        const name = p.name || p.username || '';
        let extra = '';
        if (p.user_id && String(p.user_id) !== String(uid)) {
            extra = ' <small class="text-muted">db#' + esc(p.user_id) + '</small>';
        }
        return esc(uid) + extra
            + (name ? ' <small class="text-muted">(' + esc(name) + ')</small>' : '')
            + (p.is_merchant ? ' <span class="badge bg-warning text-dark">Merchant</span>' : '');
    }
    function badge(text, cls) {
        return '<span class="badge ' + cls + '">' + esc(text) + '</span>';
    }
    function emptyTable(msg) {
        return '<div class="text-muted p-3">' + esc(msg || 'No records') + '</div>';
    }
    function table(headers, rowsHtml) {
        if (!rowsHtml) return emptyTable();
        return '<table class="table table-sm table-hover table-striped mb-0"><thead class="table-light"><tr>'
            + headers.map(h => '<th>' + h + '</th>').join('')
            + '</tr></thead><tbody>' + rowsHtml + '</tbody></table>';
    }

    function pdfText(s) {
        // jsPDF standard fonts are WinAnsi; strip chars that break/blank rendering.
        return String(s == null ? '' : s)
            .replace(/[\u2018\u2019]/g, "'")
            .replace(/[\u201C\u201D]/g, '"')
            .replace(/\u2013|\u2014/g, '-')
            .replace(/\u2022/g, '*')
            .replace(/[^\x09\x0A\x0D\x20-\x7E]/g, '?');
    }
    function pdfPerson(p) {
        if (!p) return '-';
        const uid = p.unique_user_id || p.user_id || '';
        const name = p.name || p.username || '';
        let out = String(uid);
        if (p.user_id && String(p.user_id) !== String(uid)) {
            out += ' [db#' + p.user_id + ']';
        }
        if (name) out += ' (' + name + ')';
        if (p.is_merchant) out += ' [Merchant]';
        return pdfText(out);
    }
    function pdfMetaLine(data) {
        const f = (data.filters || {});
        const parts = ['Generated: ' + new Date().toLocaleString()];
        if (f.from_date) parts.push('From: ' + f.from_date);
        if (f.to_date) parts.push('To: ' + f.to_date);
        if (f.limit) parts.push('Limit: ' + f.limit);
        return pdfText(parts.join(' | '));
    }
    function getJsPdfCtor() {
        if (window.jspdf && window.jspdf.jsPDF) return window.jspdf.jsPDF;
        if (typeof window.jsPDF === 'function') return window.jsPDF;
        return null;
    }
    function addPdfSection(doc, title, head, body, startY) {
        const pageH = doc.internal.pageSize.getHeight();
        let y = startY;
        if (y > pageH - 28) {
            doc.addPage();
            y = 14;
        }
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(11);
        doc.text(pdfText(title), 14, y);
        y += 4;
        if (!body || !body.length) {
            doc.setFont('helvetica', 'normal');
            doc.setFontSize(9);
            doc.setTextColor(100);
            doc.text('No records', 14, y + 4);
            doc.setTextColor(0);
            return y + 10;
        }
        doc.autoTable({
            startY: y,
            head: [head],
            body: body,
            theme: 'grid',
            styles: { fontSize: 7, cellPadding: 1.5, overflow: 'linebreak', valign: 'top' },
            headStyles: { fillColor: [240, 240, 240], textColor: [0, 0, 0], fontStyle: 'bold' },
            margin: { left: 14, right: 14 },
            didDrawPage: function () {
                // keep default margins
            }
        });
        return (doc.lastAutoTable && doc.lastAutoTable.finalY ? doc.lastAutoTable.finalY : y) + 8;
    }
    function buildUcrPdf(mode, data) {
        const JsPDF = getJsPdfCtor();
        if (!JsPDF) throw new Error('PDF library failed to load. Please refresh and try again.');
        const doc = new JsPDF({ orientation: 'portrait', unit: 'mm', format: 'a4' });
        if (typeof doc.autoTable !== 'function') {
            throw new Error('PDF table plugin failed to load. Please refresh and try again.');
        }

        const u = data.user || {};
        const b = data.balance || {};
        const s = data.summary || {};
        const displayId = u.unique_user_id || u.id || '';
        const title = mode === 'history' ? 'User Coin History' : 'User Coin Report';

        doc.setFont('helvetica', 'bold');
        doc.setFontSize(16);
        doc.text(title, 14, 16);

        doc.setFont('helvetica', 'normal');
        doc.setFontSize(9);
        doc.setTextColor(80);
        doc.text(pdfMetaLine(data), 14, 22);
        doc.setTextColor(0);

        let y = 28;
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(11);
        doc.text(pdfText('User #' + displayId + ' — ' + (u.name || u.username || 'User')), 14, y);
        y += 5;
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(9);
        const line1 = 'Username: ' + (u.username || '-') + ' | Email: ' + (u.email || '-')
            + ' | Phone: ' + (u.phone || '-') + ' | Country: ' + (u.country || '-');
        doc.text(pdfText(line1), 14, y, { maxWidth: 180 });
        y += 5;
        const line2 = 'Gold: ' + num(b.gold_coins) + ' | Diamond: ' + num(b.diamond_coins)
            + (u.created_at ? ' | Joined: ' + u.created_at : '')
            + (u.id && String(u.id) !== String(displayId) ? ' | db#' + u.id : '');
        doc.text(pdfText(line2), 14, y, { maxWidth: 180 });
        y += 8;

        if (mode !== 'history') {
            y = addPdfSection(doc, 'Summary', ['Metric', 'Value'], [
                ['Diamonds received (gifts)', num(s.gifts_received_diamonds)],
                ['Gold bonus from gifts', num(s.gifts_received_gold_bonus)],
                ['Gold spent sending gifts', num(s.gifts_sent_gold)],
                ['Gifts received count', String(s.gifts_received_count || 0)],
                ['Gifts sent count', String(s.gifts_sent_count || 0)],
                ['Coins IN (Gold)', num(s.coin_in_gold)],
                ['Coins OUT (Gold)', num(s.coin_out_gold)],
                ['Lucky WIN', num(s.lucky_win_coins) + ' (' + (s.lucky_win_count || 0) + ')'],
                ['Lucky LOSS', num(s.lucky_loss_coins) + ' (' + (s.lucky_loss_count || 0) + ')'],
                ['Game WIN', num(s.game_win_coins) + ' (' + (s.game_win_count || 0) + ')'],
                ['Game OUT', num(s.game_out_coins) + ' (' + (s.game_out_count || 0) + ')'],
                ['Game NET', num(s.game_net_coins)],
                ['Recharge Approved USDT', num(s.recharge_approved_usdt)],
            ].map(function (r) { return [pdfText(r[0]), pdfText(r[1])]; }), y);
        }

        y = addPdfSection(doc, 'Timeline / History (' + (data.timeline || []).length + ')',
            ['Time', 'Category', 'Result', 'Detail', 'Gold', 'Diamond'],
            (data.timeline || []).map(function (r) {
                return [pdfText(r.at), pdfText(r.category), pdfText(r.result), pdfText(r.title), num(r.gold), num(r.diamond)];
            }), y);

        if (mode === 'history') {
            return doc;
        }

        y = addPdfSection(doc, 'Coins IN',
            ['Time', 'Type', 'From', 'Gold', 'Diamond', 'Source'],
            (data.coin_in || []).map(function (r) {
                return [pdfText(r.created_at), pdfText(r.transaction_type), pdfPerson(r.sender),
                    num(r.gold), num(r.diamond), pdfText(r.source_label)];
            }), y);

        y = addPdfSection(doc, 'Coins OUT',
            ['Time', 'Type', 'To', 'Gold', 'Diamond', 'Source'],
            (data.coin_out || []).map(function (r) {
                return [pdfText(r.created_at), pdfText(r.transaction_type), pdfPerson(r.receiver),
                    num(r.gold), num(r.diamond), pdfText(r.source_label)];
            }), y);

        y = addPdfSection(doc, 'Lucky Gift',
            ['Time', 'Result', 'Bet', 'Multiplier', 'Win', 'Net', 'Mode', 'Receiver'],
            (data.lucky_gift_spins || []).map(function (r) {
                return [pdfText(r.spin_date), pdfText(r.result), num(r.gift_price), 'x' + pdfText(r.multiplier),
                    num(r.win_coins), num(r.net_coins), pdfText(r.mode), pdfPerson(r.receiver)];
            }), y);

        y = addPdfSection(doc, 'Game Transactions (SUD, HivePlay, LeaderCC, WaveGames, Fahswe)',
            ['Time', 'Result', 'Provider', 'Type', 'Coins', 'Game', 'Round', 'New Balance', 'Order'],
            (data.game_transactions || []).map(function (r) {
                return [pdfText(r.created_at), pdfText(r.result), pdfText(r.provider || ''),
                    pdfText(r.type), num(r.coins), pdfText(r.game_id), pdfText(r.round_id),
                    num(r.new_balance), pdfText(r.order_id)];
            }), y);

        y = addPdfSection(doc, 'Gifts Sent',
            ['Time', 'Gift', 'Qty', 'Gold spent', 'Coin', 'To', 'Room'],
            (data.gifts_sent || []).map(function (r) {
                return [pdfText(r.created_at), pdfText(r.gift_name || ('#' + r.gift_id)),
                    pdfText(r.quantity || 1), num(r.gold_spent || r.total_price || r.gift_price),
                    pdfText(r.coin_type || ''), pdfPerson(r.receiver), pdfText(r.room_id || '')];
            }), y);

        y = addPdfSection(doc, 'Gifts Received',
            ['Time', 'Gift', 'Qty', 'Diamonds', 'Gold bonus', 'From', 'Room'],
            (data.gifts_received || []).map(function (r) {
                return [pdfText(r.created_at), pdfText(r.gift_name || ('#' + r.gift_id)),
                    pdfText(r.quantity || 1), num(r.diamonds_received || r.total_price || r.gift_price),
                    num(r.gold_bonus), pdfPerson(r.sender), pdfText(r.room_id || '')];
            }), y);

        y = addPdfSection(doc, 'Merchant Transfers',
            ['Time', 'Dir', 'Type', 'Other', 'Gold', 'Diamond', 'Source'],
            (data.merchant_transfers || []).map(function (r) {
                const other = r.direction === 'IN' ? r.sender : r.receiver;
                return [pdfText(r.created_at), pdfText(r.direction), pdfText(r.transaction_type),
                    pdfPerson(other), num(r.gold), num(r.diamond), pdfText(r.source_label)];
            }), y);

        y = addPdfSection(doc, 'Recharge Proofs',
            ['Submitted At', 'USDT', 'Status', 'TXID', 'Email', 'Reviewed At', 'Note'],
            (data.recharges || []).map(function (r) {
                return [pdfText(r.created_at), num(r.amount_usdt), pdfText(r.status), pdfText(r.txid),
                    pdfText(r.applicant_email || ''), pdfText(r.reviewed_at || '-'), pdfText(r.admin_note || '')];
            }), y);

        addPdfSection(doc, 'Admin Adjustments',
            ['Time', 'Admin', 'Operation', 'Gold', 'Diamond', 'Reason'],
            (data.admin_adjustments || []).map(function (r) {
                return [pdfText(r.created_at), '#' + pdfText(r.admin_id), pdfText(r.operation),
                    num(r.gold_coins), num(r.diamond_coins), pdfText(r.reason || '')];
            }), y);

        return doc;
    }
    function downloadUcrPdf(mode) {
        if (!ucrLastData) {
            alert('Load the report first.');
            return;
        }
        const btnId = mode === 'history' ? 'ucrPdfHistBtn' : 'ucrPdfFullBtn';
        const btn = document.getElementById(btnId);
        const originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="mdi mdi-loading mdi-spin"></i> Generating...';

        try {
            const u = ucrLastData.user || {};
            const uid = u.unique_user_id || u.id || 'user';
            const datePart = new Date().toISOString().slice(0, 10);
            const filename = mode === 'history'
                ? 'user-coin-history-' + uid + '-' + datePart + '.pdf'
                : 'user-coin-report-' + uid + '-' + datePart + '.pdf';

            const doc = buildUcrPdf(mode, ucrLastData);
            // Prefer blob download so browsers don't navigate to a blank tab.
            const blob = doc.output('blob');
            if (!blob || blob.size < 100) {
                throw new Error('Generated PDF was empty');
            }
            if (window.navigator && window.navigator.msSaveOrOpenBlob) {
                window.navigator.msSaveOrOpenBlob(blob, filename);
            } else {
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = filename;
                a.rel = 'noopener';
                a.style.display = 'none';
                document.body.appendChild(a);
                a.click();
                setTimeout(function () {
                    URL.revokeObjectURL(url);
                    a.remove();
                }, 1500);
            }
        } catch (err) {
            console.error('UCR PDF error', err);
            alert((err && err.message) ? err.message : 'Could not generate PDF');
        } finally {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        }
    }

    function renderReport(data) {
        const u = data.user || {};
        const b = data.balance || {};
        const s = data.summary || {};

        document.getElementById('ucrUserCard').innerHTML =
            '<div class="row">'
            + '<div class="col-md-8">'
            + '<h4 class="mb-1">#' + esc(u.unique_user_id || u.id) + ' — ' + esc(u.name || u.username || 'User') + '</h4>'
            + '<div class="text-muted">'
            + 'Unique ID: <strong>' + esc(u.unique_user_id || '-') + '</strong> &nbsp;|&nbsp; '
            + 'DB id: ' + esc(u.id) + ' &nbsp;|&nbsp; '
            + 'Username: <strong>' + esc(u.username || '-') + '</strong> &nbsp;|&nbsp; '
            + 'Email: ' + esc(u.email || '-') + ' &nbsp;|&nbsp; '
            + 'Phone: ' + esc(u.phone || '-') + ' &nbsp;|&nbsp; '
            + 'Country: ' + esc(u.country || '-')
            + '</div>'
            + '<div class="mt-2">'
            + (u.is_merchant ? badge('Merchant', 'bg-warning text-dark') + ' ' : '')
            + (u.host ? badge('Host', 'bg-info') + ' ' : '')
            + (u.is_banned ? badge('Banned', 'bg-danger') + ' ' : '')
            + ' VIP ' + esc(u.vip_level || 0) + ' / SVIP ' + esc(u.svip_level || 0)
            + (u.created_at ? ' &nbsp;|&nbsp; Joined: ' + esc(u.created_at) : '')
            + '</div></div>'
            + '<div class="col-md-4 text-md-end">'
            + '<div><strong>Gold:</strong> <span class="text-warning fs-4">' + num(b.gold_coins) + '</span></div>'
            + '<div><strong>Diamond:</strong> <span class="text-info fs-4">' + num(b.diamond_coins) + '</span></div>'
            + '</div></div>';

        document.getElementById('ucrSummary').innerHTML =
            [
                ['Diamonds received (gifts)', num(s.gifts_received_diamonds), 'bg-info text-white'],
                ['Gold bonus from gifts', num(s.gifts_received_gold_bonus), 'bg-success text-white'],
                ['Gold spent sending gifts', num(s.gifts_sent_gold), 'bg-warning text-dark'],
                ['Gifts received count', String(s.gifts_received_count || 0), 'bg-primary text-white'],
                ['Coins IN (Gold)', num(s.coin_in_gold), 'bg-success text-white'],
                ['Coins OUT (Gold)', num(s.coin_out_gold), 'bg-danger text-white'],
                ['Lucky WIN', num(s.lucky_win_coins) + ' (' + (s.lucky_win_count || 0) + ')', 'bg-primary text-white'],
                ['Lucky LOSS', num(s.lucky_loss_coins) + ' (' + (s.lucky_loss_count || 0) + ')', 'bg-secondary text-white'],
                ['Game WIN', num(s.game_win_coins) + ' (' + (s.game_win_count || 0) + ')', 'bg-info text-white'],
                ['Game OUT', num(s.game_out_coins) + ' (' + (s.game_out_count || 0) + ')', 'bg-dark text-white'],
                ['Game NET', num(s.game_net_coins), (parseFloat(s.game_net_coins || 0) >= 0 ? 'bg-success text-white' : 'bg-danger text-white')],
                ['Gifts Sent total', num(s.gifts_sent_total), 'bg-warning text-dark'],
                ['Recharge Approved USDT', num(s.recharge_approved_usdt), 'bg-warning text-dark'],
            ].map(function (x) {
                return '<div class="col-md-4 col-lg-3"><div class="ucr-stat ' + x[2] + '"><small>' + x[0]
                    + '</small><h3>' + x[1] + '</h3></div></div>';
            }).join('');

        // Timeline
        let tl = '';
        (data.timeline || []).forEach(function (r) {
            const cls = r.result === 'IN' || r.result === 'WIN' || r.result === 'APPROVED'
                ? 'ucr-badge-in' : (r.result === 'LOSS' || r.result === 'OUT' ? 'ucr-badge-out' : 'bg-secondary');
            tl += '<tr><td>' + esc(r.at) + '</td><td>' + badge(r.category, 'bg-dark') + '</td><td>'
                + badge(r.result, cls) + '</td><td>' + esc(r.title) + '</td><td>' + num(r.gold)
                + '</td><td>' + num(r.diamond) + '</td></tr>';
        });
        document.getElementById('tblTimeline').innerHTML = table(
            ['Time', 'Category', 'Result', 'Detail', 'Gold', 'Diamond'], tl
        );

        // Coin IN
        let cin = '';
        (data.coin_in || []).forEach(function (r) {
            cin += '<tr><td>' + esc(r.created_at) + '</td><td>' + esc(r.transaction_type) + '</td><td>'
                + person(r.sender) + '</td><td>' + num(r.gold) + '</td><td>' + num(r.diamond)
                + '</td><td>' + esc(r.source_label) + '</td><td>' + esc(r.description || '') + '</td></tr>';
        });
        document.getElementById('tblCoinIn').innerHTML = table(
            ['Time', 'Type', 'From', 'Gold', 'Diamond', 'Source', 'Description'], cin
        );

        // Coin OUT
        let cout = '';
        (data.coin_out || []).forEach(function (r) {
            cout += '<tr><td>' + esc(r.created_at) + '</td><td>' + esc(r.transaction_type) + '</td><td>'
                + person(r.receiver) + '</td><td>' + num(r.gold) + '</td><td>' + num(r.diamond)
                + '</td><td>' + esc(r.source_label) + '</td><td>' + esc(r.description || '') + '</td></tr>';
        });
        document.getElementById('tblCoinOut').innerHTML = table(
            ['Time', 'Type', 'To', 'Gold', 'Diamond', 'Source', 'Description'], cout
        );

        // Lucky
        let lucky = '';
        (data.lucky_gift_spins || []).forEach(function (r) {
            lucky += '<tr><td>' + esc(r.spin_date) + '</td><td>'
                + badge(r.result, r.result === 'WIN' ? 'ucr-badge-win' : 'ucr-badge-loss')
                + '</td><td>' + num(r.gift_price) + '</td><td>x' + esc(r.multiplier)
                + '</td><td>' + num(r.win_coins) + '</td><td>' + num(r.net_coins)
                + '</td><td>' + esc(r.mode) + '</td><td>' + person(r.receiver) + '</td></tr>';
        });
        document.getElementById('tblLucky').innerHTML = table(
            ['Time', 'Result', 'Bet', 'Multiplier', 'Win Coins', 'Net', 'Mode', 'Receiver'], lucky
        );

        // Game win/out
        let gameHtml = '<h6 class="mt-1">Per game summary</h6>';
        let gsum = '';
        (data.game_by_game || []).forEach(function (r) {
            gsum += '<tr><td>' + esc(r.game_id) + '</td><td>' + num(r.win_coins)
                + ' <small>(' + esc(r.win_count) + ')</small></td><td>' + num(r.out_coins)
                + ' <small>(' + esc(r.out_count) + ')</small></td><td>' + num(r.net_coins) + '</td></tr>';
        });
        gameHtml += table(['Game ID', 'Win Coins', 'Out Coins', 'Net'], gsum);
        gameHtml += '<h6 class="mt-3">All game transactions (SUD, HivePlay, LeaderCC, WaveGames, Fahswe)</h6>';
        let gtx = '';
        (data.game_transactions || []).forEach(function (r) {
            let badgeClass = 'ucr-badge-out';
            if (r.result === 'WIN') badgeClass = 'ucr-badge-win';
            if (r.result === 'RESTORE') badgeClass = 'ucr-badge-restore';
            gtx += '<tr><td>' + esc(r.created_at) + '</td><td>'
                + badge(r.result, badgeClass)
                + '</td><td>' + esc(r.provider || '')
                + '</td><td>' + esc(r.type) + '</td><td>' + num(r.coins)
                + '</td><td>' + esc(r.game_id) + '</td><td>' + esc(r.round_id)
                + '</td><td>' + num(r.new_balance) + '</td><td>' + esc(r.order_id) + '</td></tr>';
        });
        gameHtml += table(['Time', 'Result', 'Provider', 'Type', 'Coins', 'Game', 'Round', 'New Balance', 'Order'], gtx);
        document.getElementById('tblGame').innerHTML = gameHtml;

        let gifts = '';
        const shownR = s.gifts_received_shown || (data.gifts_received || []).length;
        const totalR = s.gifts_received_count || shownR;
        const shownS = s.gifts_sent_shown || (data.gifts_sent || []).length;
        const totalS = s.gifts_sent_count || shownS;
        if ((data.gifts_by_day || []).length) {
            let days = '';
            data.gifts_by_day.forEach(function (r) {
                days += '<tr><td>' + esc(r.date) + '</td><td>' + esc(r.gifts)
                    + '</td><td>' + num(r.diamonds) + '</td><td>' + num(r.gold_bonus) + '</td></tr>';
            });
            gifts += '<h6 class="mt-2">Diamonds received by day</h6>';
            gifts += table(['Date', 'Gifts', 'Diamonds', 'Gold bonus'], days);
        }
        gifts += '<h6 class="mt-3">Received — showing ' + shownR + ' of ' + totalR + ' gifts (totals above are full)</h6>';
        let gr = '';
        (data.gifts_received || []).forEach(function (r) {
            gr += '<tr><td>' + esc(r.created_at) + '</td><td>' + esc(r.gift_name || ('#' + r.gift_id))
                + '</td><td>' + esc(r.quantity || 1) + '</td><td>' + num(r.total_price || r.gift_price)
                + '</td><td>' + num(r.diamonds_received) + '</td><td>' + num(r.gold_bonus)
                + '</td><td>' + person(r.sender) + '</td><td>' + esc(r.room_id || '') + '</td></tr>';
        });
        gifts += table(['Time', 'Gift', 'Qty', 'Total', 'Diamonds got', 'Gold bonus', 'From (sender)', 'Room'], gr);
        gifts += '<h6 class="mt-3">Sent — showing ' + shownS + ' of ' + totalS + ' gifts</h6>';
        let gs = '';
        (data.gifts_sent || []).forEach(function (r) {
            gs += '<tr><td>' + esc(r.created_at) + '</td><td>' + esc(r.gift_name || ('#' + r.gift_id))
                + '</td><td>' + esc(r.quantity || 1) + '</td><td>' + num(r.gold_spent || r.total_price || r.gift_price)
                + '</td><td>' + esc(r.coin_type || '')
                + '</td><td>' + person(r.receiver) + '</td><td>' + esc(r.room_id || '') + '</td></tr>';
        });
        gifts += table(['Time', 'Gift', 'Qty', 'Gold spent', 'Paid with', 'To (receiver)', 'Room'], gs);
        gifts += '<h6 class="mt-3">Gold bonus log (5% of diamonds)</h6>';
        let gb = '';
        (data.gift_gold_bonus_log || []).forEach(function (r) {
            gb += '<tr><td>' + esc(r.created_at) + '</td><td>' + num(r.diamonds_received)
                + '</td><td>' + num(r.gold_bonus) + '</td><td>' + esc(r.source || '') + '</td></tr>';
        });
        gifts += table(['Time', 'Diamonds in that gift', 'Gold credited', 'Source'], gb);
        document.getElementById('tblGifts').innerHTML = gifts;

        // Merchant
        let mer = '';
        (data.merchant_transfers || []).forEach(function (r) {
            const other = r.direction === 'IN' ? r.sender : r.receiver;
            mer += '<tr><td>' + esc(r.created_at) + '</td><td>' + badge(r.direction, r.direction === 'IN' ? 'ucr-badge-in' : 'ucr-badge-out')
                + '</td><td>' + esc(r.transaction_type) + '</td><td>' + person(other)
                + '</td><td>' + num(r.gold) + '</td><td>' + num(r.diamond)
                + '</td><td>' + esc(r.source_label) + '</td></tr>';
        });
        document.getElementById('tblMerchant').innerHTML = table(
            ['Time', 'Dir', 'Type', 'Merchant / Other', 'Gold', 'Diamond', 'Source'], mer
        );

        // Recharge
        let rec = '';
        (data.recharges || []).forEach(function (r) {
            rec += '<tr><td>' + esc(r.created_at) + '</td><td>' + num(r.amount_usdt)
                + '</td><td>' + badge(r.status, r.status === 'approved' ? 'ucr-badge-in' : (r.status === 'rejected' ? 'ucr-badge-out' : 'bg-warning text-dark'))
                + '</td><td>' + esc(r.txid) + '</td><td>' + esc(r.applicant_email || '')
                + '</td><td>' + esc(r.reviewed_at || '-') + '</td><td>' + esc(r.admin_note || '') + '</td></tr>';
        });
        document.getElementById('tblRecharge').innerHTML = table(
            ['Submitted At', 'USDT', 'Status', 'TXID', 'Email', 'Reviewed At', 'Note'], rec
        );

        // Admin
        let adm = '';
        (data.admin_adjustments || []).forEach(function (r) {
            adm += '<tr><td>' + esc(r.created_at) + '</td><td>Admin #' + esc(r.admin_id)
                + '</td><td>' + esc(r.operation) + '</td><td>' + num(r.gold_coins)
                + '</td><td>' + num(r.diamond_coins) + '</td><td>' + esc(r.reason || '') + '</td></tr>';
        });
        document.getElementById('tblAdmin').innerHTML = table(
            ['Time', 'Admin', 'Operation', 'Gold', 'Diamond', 'Reason'], adm
        );

        ucrLastData = data;
        document.getElementById('ucrResult').style.display = 'block';
        document.getElementById('ucrPdfActions').style.display = 'flex';
    }

    function loadReport() {
        const userId = document.getElementById('ucrUserId').value.trim();
        const err = document.getElementById('ucrError');
        err.style.display = 'none';
        if (!userId) {
            err.style.display = 'block';
            err.textContent = 'User ID required';
            return;
        }
        const params = new URLSearchParams({
            action: 'report',
            user_id: userId,
            limit: document.getElementById('ucrLimit').value
        });
        const from = document.getElementById('ucrFrom').value;
        const to = document.getElementById('ucrTo').value;
        if (from) params.set('from_date', from);
        if (to) params.set('to_date', to);

        document.getElementById('ucrLoading').style.display = 'block';
        document.getElementById('ucrResult').style.display = 'none';

        fetch(API_BASE + '/admin_user_coin_report_api.php?' + params.toString())
            .then(r => r.json())
            .then(function (json) {
                document.getElementById('ucrLoading').style.display = 'none';
                if (!json || json.status !== 'success') {
                    err.style.display = 'block';
                    err.textContent = (json && json.message) ? json.message : 'Failed to load report';
                    return;
                }
                renderReport(json.data);
            })
            .catch(function (e) {
                document.getElementById('ucrLoading').style.display = 'none';
                err.style.display = 'block';
                err.textContent = 'Network error: ' + e;
            });
    }

    document.getElementById('ucrLoadBtn').addEventListener('click', loadReport);
    document.getElementById('ucrUserId').addEventListener('keydown', function (e) {
        if (e.key === 'Enter') loadReport();
    });
    document.getElementById('ucrPdfFullBtn').addEventListener('click', function () {
        downloadUcrPdf('full');
    });
    document.getElementById('ucrPdfHistBtn').addEventListener('click', function () {
        downloadUcrPdf('history');
    });
})();
</script>

<?php endif; ?>

<?php
if (function_exists('foot')) {
    foot();
}
?>
