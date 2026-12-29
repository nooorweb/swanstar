<?php
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

head();

$hasAccess = check_access('user_coin_report');
?>

<style>
.gwr-stat { border-radius: 10px; padding: 16px; margin-bottom: 12px; color: #fff; }
.gwr-stat h3 { margin: 0; font-size: 1.35rem; }
.gwr-stat small { opacity: .9; }
.gwr-win { background: #0d6efd; }
.gwr-out { background: #dc3545; }
.gwr-net { background: #198754; }
.gwr-table-wrap { max-height: 520px; overflow: auto; }
#gwrLoading, #gwrResult { display: none; }
</style>

<h1 class="mb-2"><i class="mdi mdi-gamepad-variant"></i> Game Win Report</h1>
<p class="text-muted mb-4">Sirf game ki win aur out. SUD, HivePlay, LeaderCC, WaveGames, Fahswe. Time server ka hai, Pakistan se 5 ghante peeche.</p>

<?php if (!$hasAccess): ?>
    <div class="alert alert-danger">You do not have permission for this page.</div>
<?php else: ?>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label"><strong>User ID / Unique ID</strong></label>
                <input type="text" class="form-control" id="gwrUserId" placeholder="e.g. 80032572">
            </div>
            <div class="col-md-2">
                <label class="form-label">From date</label>
                <input type="date" class="form-control" id="gwrFrom">
            </div>
            <div class="col-md-2">
                <label class="form-label">To date</label>
                <input type="date" class="form-control" id="gwrTo">
            </div>
            <div class="col-md-2">
                <label class="form-label">Limit</label>
                <select class="form-control" id="gwrLimit">
                    <option value="200">200</option>
                    <option value="500" selected>500</option>
                    <option value="1000">1000</option>
                    <option value="2000">2000</option>
                </select>
            </div>
            <div class="col-md-3">
                <button class="btn btn-primary w-100" id="gwrLoadBtn" type="button">Load games</button>
            </div>
        </div>
        <div id="gwrLoading" class="mt-3 text-primary">Loading...</div>
        <div id="gwrError" class="alert alert-danger mt-3" style="display:none;"></div>
    </div>
</div>

<div id="gwrResult">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div id="gwrWho"></div>
        <button type="button" class="btn btn-danger btn-sm" id="gwrPdfBtn">
            <i class="mdi mdi-file-pdf-box"></i> Download PDF
        </button>
    </div>
    <div class="row">
        <div class="col-md-4"><div class="gwr-stat gwr-win"><small>Win</small><h3 id="gwrWin">0</h3></div></div>
        <div class="col-md-4"><div class="gwr-stat gwr-out"><small>Out</small><h3 id="gwrOut">0</h3></div></div>
        <div class="col-md-4"><div class="gwr-stat gwr-net"><small>Net</small><h3 id="gwrNet">0</h3></div></div>
    </div>
    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <h5>Per game</h5>
            <div class="table-responsive gwr-table-wrap">
                <table class="table table-sm table-striped">
                    <thead><tr><th>Game</th><th>Wins</th><th>Win coins</th><th>Outs</th><th>Out coins</th><th>Net</th></tr></thead>
                    <tbody id="gwrByGame"></tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="card shadow-sm">
        <div class="card-body">
            <h5>Every bet and win</h5>
            <div class="table-responsive gwr-table-wrap">
                <table class="table table-sm table-striped">
                    <thead><tr><th>Time</th><th>Result</th><th>Provider</th><th>Type</th><th>Coins</th><th>Game</th><th>Round</th><th>Wallet after</th></tr></thead>
                    <tbody id="gwrRows"></tbody>
                </table>
            </div>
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
    let lastData = null;

    function num(v) {
        const n = Number(v || 0);
        return n.toLocaleString(undefined, { maximumFractionDigits: 2 });
    }
    function esc(v) {
        return String(v == null ? '' : v)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    function load() {
        const userId = document.getElementById('gwrUserId').value.trim();
        const err = document.getElementById('gwrError');
        err.style.display = 'none';
        if (!userId) {
            err.style.display = 'block';
            err.textContent = 'User ID required';
            return;
        }
        const params = new URLSearchParams({
            action: 'report',
            user_id: userId,
            limit: document.getElementById('gwrLimit').value
        });
        const from = document.getElementById('gwrFrom').value;
        const to = document.getElementById('gwrTo').value;
        if (from) params.set('from_date', from);
        if (to) params.set('to_date', to);

        document.getElementById('gwrLoading').style.display = 'block';
        document.getElementById('gwrResult').style.display = 'none';

        fetch(API_BASE + '/admin_user_coin_report_api.php?' + params.toString())
            .then(function (r) { return r.json(); })
            .then(function (json) {
                document.getElementById('gwrLoading').style.display = 'none';
                if (!json || json.status !== 'success') {
                    err.style.display = 'block';
                    err.textContent = (json && json.message) ? json.message : 'Failed to load';
                    return;
                }
                const data = json.data || {};
                const s = data.summary || {};
                const u = data.user || {};
                document.getElementById('gwrWho').textContent =
                    (u.name || u.username || 'User') + '  ·  ID ' + (u.id || '') +
                    (u.unique_user_id ? '  ·  ' + u.unique_user_id : '');
                document.getElementById('gwrWin').textContent =
                    num(s.game_win_coins) + '  (' + num(s.game_win_count) + ')';
                document.getElementById('gwrOut').textContent =
                    num(s.game_out_coins) + '  (' + num(s.game_out_count) + ')';
                document.getElementById('gwrNet').textContent = num(s.game_net_coins);

                let by = '';
                (data.game_by_game || []).forEach(function (r) {
                    by += '<tr><td>' + esc(r.game_id) + '</td><td>' + esc(r.win_count)
                        + '</td><td>' + num(r.win_coins) + '</td><td>' + esc(r.out_count)
                        + '</td><td>' + num(r.out_coins) + '</td><td>' + num(r.net_coins) + '</td></tr>';
                });
                document.getElementById('gwrByGame').innerHTML = by || '<tr><td colspan="6">No games</td></tr>';

                let rows = '';
                (data.game_transactions || []).forEach(function (r) {
                    rows += '<tr><td>' + esc(r.created_at) + '</td><td>' + esc(r.result)
                        + '</td><td>' + esc(r.provider || '') + '</td><td>' + esc(r.type)
                        + '</td><td>' + num(r.coins) + '</td><td>' + esc(r.game_id)
                        + '</td><td>' + esc(r.round_id) + '</td><td>' + num(r.new_balance) + '</td></tr>';
                });
                document.getElementById('gwrRows').innerHTML = rows || '<tr><td colspan="8">No game rows</td></tr>';
                lastData = data;
                document.getElementById('gwrResult').style.display = 'block';
            })
            .catch(function () {
                document.getElementById('gwrLoading').style.display = 'none';
                err.style.display = 'block';
                err.textContent = 'Failed to load';
            });
    }

    function pdfText(s) {
        return String(s == null ? '' : s)
            .replace(/[\u2018\u2019]/g, "'")
            .replace(/[\u201C\u201D]/g, '"')
            .replace(/\u2013|\u2014/g, '-')
            .replace(/[^\x09\x0A\x0D\x20-\x7E]/g, '?');
    }
    function getJsPdfCtor() {
        if (window.jspdf && window.jspdf.jsPDF) return window.jspdf.jsPDF;
        if (typeof window.jsPDF === 'function') return window.jsPDF;
        return null;
    }
    function downloadPdf() {
        if (!lastData) {
            alert('Load the report first.');
            return;
        }
        const btn = document.getElementById('gwrPdfBtn');
        const originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="mdi mdi-loading mdi-spin"></i> Generating...';
        try {
            const JsPDF = getJsPdfCtor();
            if (!JsPDF) throw new Error('PDF library failed to load. Please refresh and try again.');
            const doc = new JsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4' });
            if (typeof doc.autoTable !== 'function') {
                throw new Error('PDF table plugin failed to load. Please refresh and try again.');
            }
            const u = lastData.user || {};
            const s = lastData.summary || {};
            const f = lastData.filters || {};
            const uid = u.unique_user_id || u.id || 'user';
            doc.setFont('helvetica', 'bold');
            doc.setFontSize(16);
            doc.text('Game Win Report', 14, 14);
            doc.setFont('helvetica', 'normal');
            doc.setFontSize(9);
            doc.setTextColor(80);
            const meta = ['Generated: ' + new Date().toLocaleString()];
            if (f.from_date) meta.push('From: ' + f.from_date);
            if (f.to_date) meta.push('To: ' + f.to_date);
            meta.push('Server time is 5 hours behind Pakistan');
            doc.text(pdfText(meta.join(' | ')), 14, 20);
            doc.setTextColor(0);
            doc.setFont('helvetica', 'bold');
            doc.setFontSize(11);
            doc.text(pdfText((u.name || u.username || 'User') + '  ID ' + (u.id || '')
                + (u.unique_user_id ? '  ' + u.unique_user_id : '')), 14, 28);
            doc.setFont('helvetica', 'normal');
            doc.setFontSize(10);
            doc.text(pdfText('Win ' + num(s.game_win_coins) + ' (' + num(s.game_win_count) + ')'
                + '    Out ' + num(s.game_out_coins) + ' (' + num(s.game_out_count) + ')'
                + '    Net ' + num(s.game_net_coins)), 14, 34);

            doc.autoTable({
                startY: 40,
                head: [['Game', 'Wins', 'Win coins', 'Outs', 'Out coins', 'Net']],
                body: (lastData.game_by_game || []).map(function (r) {
                    return [pdfText(r.game_id), pdfText(r.win_count), num(r.win_coins),
                        pdfText(r.out_count), num(r.out_coins), num(r.net_coins)];
                }),
                theme: 'grid',
                styles: { fontSize: 8, cellPadding: 1.5 },
                headStyles: { fillColor: [36, 48, 68], textColor: 255 },
                margin: { left: 14, right: 14 }
            });
            const after = doc.lastAutoTable && doc.lastAutoTable.finalY ? doc.lastAutoTable.finalY : 40;
            doc.autoTable({
                startY: after + 8,
                head: [['Time', 'Result', 'Provider', 'Type', 'Coins', 'Game', 'Round', 'Wallet after']],
                body: (lastData.game_transactions || []).map(function (r) {
                    return [pdfText(r.created_at), pdfText(r.result), pdfText(r.provider || ''),
                        pdfText(r.type), num(r.coins), pdfText(r.game_id), pdfText(r.round_id),
                        num(r.new_balance)];
                }),
                theme: 'grid',
                styles: { fontSize: 7, cellPadding: 1.4, overflow: 'linebreak' },
                headStyles: { fillColor: [36, 48, 68], textColor: 255 },
                margin: { left: 14, right: 14 },
                didDrawPage: function (hook) {
                    if (hook.pageNumber > 1) {
                        doc.setFontSize(8);
                        doc.setTextColor(120);
                        doc.text(pdfText('Game Win Report  ' + uid), 14, 8);
                        doc.setTextColor(0);
                    }
                }
            });

            const filename = 'game-win-report-' + uid + '-' + new Date().toISOString().slice(0, 10) + '.pdf';
            const blob = doc.output('blob');
            if (!blob || blob.size < 100) throw new Error('Generated PDF was empty');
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
        } catch (err) {
            alert((err && err.message) ? err.message : 'Could not generate PDF');
        } finally {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        }
    }

    document.getElementById('gwrLoadBtn').addEventListener('click', load);
    document.getElementById('gwrPdfBtn').addEventListener('click', downloadPdf);
    document.getElementById('gwrUserId').addEventListener('keydown', function (e) {
        if (e.key === 'Enter') load();
    });
})();
</script>
<?php endif; ?>
<?php foot(); ?>
