import json
import os
import subprocess
import sys

if sys.platform == 'win32':
    sys.stdout.reconfigure(encoding='utf-8', errors='replace')

# 1. Load the verified data
with open('verified_withdrawn_agencies.json', 'r', encoding='utf-8') as f:
    agencies = json.load(f)

# Filter for the 24 agencies with active cash withdrawals that went into minus
withdrawn_minus_agencies = []
for ag in agencies:
    appr_pend = [w for w in ag['withdrawal_requests'] if w['withdrawal_status'] in ('approved', 'pending')]
    wrec = ag['withdrawal_records']
    tot_w = sum(float(w['withdrawn_amount']) for w in appr_pend) + sum(float(w['withdrawn_amount']) for w in wrec)
    if tot_w > 0 and ag['balance_after_reversal_snapshot'] < 0:
        withdrawn_minus_agencies.append((ag, tot_w))

print(f"Total agencies to include in PDF: {len(withdrawn_minus_agencies)}")

# Totals
total_orig_sal = sum(ag['original_salary_diamonds'] for ag, w in withdrawn_minus_agencies)
total_reverted = sum(ag['reverted_salary_diamonds'] for ag, w in withdrawn_minus_agencies)
total_withdrawn = sum(w for ag, w in withdrawn_minus_agencies)
total_minus = sum(ag['balance_after_reversal_snapshot'] for ag, w in withdrawn_minus_agencies)
total_usd = sum(ag['host_salary_usd'] for ag, w in withdrawn_minus_agencies)

html_content = f"""<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Pre-Reversal Agency Salary Withdrawal Audit Report - 2026-09-H2</title>
<style>
    @page {{
        size: A4 landscape;
        margin: 10mm 12mm 12mm 12mm;
    }}
    * {{
        box-sizing: border-box;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }}
    body {{
        font-family: 'Segoe UI', -apple-system, BlinkMacSystemFont, Roboto, Helvetica, Arial, sans-serif;
        color: #1e293b;
        background-color: #ffffff;
        margin: 0;
        padding: 0;
        font-size: 11px;
        line-height: 1.4;
    }}
    .header {{
        border-bottom: 2px solid #3b82f6;
        padding-bottom: 12px;
        margin-bottom: 16px;
        display: flex;
        justify-content: space-between;
        align-items: flex-end;
    }}
    .title-area h1 {{
        font-size: 20px;
        font-weight: 800;
        color: #0f172a;
        margin: 0 0 4px 0;
        letter-spacing: -0.3px;
    }}
    .title-area .subtitle {{
        font-size: 11px;
        color: #64748b;
        font-weight: 500;
    }}
    .meta-box {{
        text-align: right;
        font-size: 10px;
        color: #475569;
        line-height: 1.5;
    }}
    .badge-cycle {{
        display: inline-block;
        background: #eff6ff;
        color: #1d4ed8;
        font-weight: 700;
        padding: 3px 8px;
        border-radius: 4px;
        font-size: 10px;
        border: 1px solid #bfdbfe;
    }}
    .kpi-grid {{
        display: grid;
        grid-template-columns: repeat(5, 1fr);
        gap: 10px;
        margin-bottom: 18px;
    }}
    .kpi-card {{
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 6px;
        padding: 10px 12px;
    }}
    .kpi-card.alert {{
        background: #fef2f2;
        border-color: #fecaca;
    }}
    .kpi-card.success {{
        background: #f0fdf4;
        border-color: #bbf7d0;
    }}
    .kpi-card .kpi-label {{
        font-size: 9px;
        text-transform: uppercase;
        font-weight: 700;
        color: #64748b;
        margin-bottom: 4px;
        letter-spacing: 0.5px;
    }}
    .kpi-card.alert .kpi-label {{
        color: #991b1b;
    }}
    .kpi-card .kpi-value {{
        font-size: 15px;
        font-weight: 800;
        color: #0f172a;
    }}
    .kpi-card.alert .kpi-value {{
        color: #dc2626;
    }}
    .kpi-card .kpi-sub {{
        font-size: 9px;
        color: #94a3b8;
        margin-top: 2px;
    }}
    table.data-table {{
        width: 100%;
        border-collapse: collapse;
        font-size: 10px;
        margin-bottom: 20px;
    }}
    table.data-table th {{
        background: #0f172a;
        color: #ffffff;
        font-weight: 600;
        text-align: left;
        padding: 8px 6px;
        border: 1px solid #0f172a;
        font-size: 9.5px;
        letter-spacing: 0.2px;
    }}
    table.data-table th.num, table.data-table td.num {{
        text-align: right;
    }}
    table.data-table th.center, table.data-table td.center {{
        text-align: center;
    }}
    table.data-table td {{
        padding: 6px 6px;
        border: 1px solid #e2e8f0;
        vertical-align: middle;
    }}
    table.data-table tbody tr:nth-child(even) {{
        background-color: #f8fafc;
    }}
    .agency-name {{
        font-weight: 700;
        color: #0f172a;
    }}
    .agency-sub {{
        font-size: 8.5px;
        color: #64748b;
    }}
    .owner-info {{
        font-size: 9.5px;
        color: #334155;
    }}
    .badge {{
        display: inline-block;
        padding: 2px 5px;
        border-radius: 3px;
        font-size: 8.5px;
        font-weight: 700;
    }}
    .badge-approved {{
        background: #dcfce7;
        color: #15803d;
    }}
    .badge-pending {{
        background: #fef3c7;
        color: #b45309;
    }}
    .minus-text {{
        color: #dc2626;
        font-weight: 700;
    }}
    .withdrawn-text {{
        color: #ea580c;
        font-weight: 700;
    }}
    .method-tag {{
        font-size: 8.5px;
        color: #475569;
        background: #f1f5f9;
        padding: 2px 4px;
        border-radius: 3px;
        display: inline-block;
        border: 1px solid #e2e8f0;
    }}
    .footer-summary {{
        border-top: 2px solid #0f172a;
        background: #f1f5f9;
        font-weight: 700;
    }}
    .footer-summary td {{
        padding: 8px 6px;
        font-size: 10px;
    }}
    .page-break {{
        page-break-before: always;
    }}
    .section-title {{
        font-size: 13px;
        font-weight: 700;
        color: #0f172a;
        margin: 16px 0 8px 0;
        padding-bottom: 4px;
        border-bottom: 1.5px solid #cbd5e1;
    }}
    .audit-notes {{
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 6px;
        padding: 12px 16px;
        font-size: 9.5px;
        color: #334155;
        margin-top: 15px;
    }}
    .audit-notes h4 {{
        margin: 0 0 6px 0;
        font-size: 10.5px;
        color: #0f172a;
    }}
    .audit-notes ul {{
        margin: 0;
        padding-left: 18px;
    }}
    .audit-notes li {{
        margin-bottom: 4px;
    }}
</style>
</head>
<body>

<div class="header">
    <div class="title-area">
        <h1>SUKOON STAR &bull; Pre-Reversal Salary Withdrawal Audit Report</h1>
        <div class="subtitle">Official Verification of Agencies that Withdrew Funds Prior to Salary Reversal (Deficit Balances)</div>
    </div>
    <div class="meta-box">
        <div><span class="badge-cycle">Period: 2026-09-H2 (Sept 16–30)</span></div>
        <div>Payout Dispatched: <strong>Oct 1, 2026, 15:38–15:40</strong></div>
        <div>Salary Reversal: <strong>Oct 2, 2026, 08:35:26</strong></div>
        <div>Report Generated: <strong>{subprocess.check_output(['python', '-c', 'from datetime import datetime; print(datetime.now().strftime(\"%Y-%m-%d %H:%M:%S\"))']).decode().strip()}</strong></div>
    </div>
</div>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-label">Affected Agencies</div>
        <div class="kpi-value">{len(withdrawn_minus_agencies)} Agencies</div>
        <div class="kpi-sub">Withdrew cash before reversal</div>
    </div>
    <div class="kpi-card alert">
        <div class="kpi-label">Total Cash Withdrawn</div>
        <div class="kpi-value">{total_withdrawn:,.0f}</div>
        <div class="kpi-sub">Diamonds cashed out</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Original Salary Dispatched</div>
        <div class="kpi-value">{total_orig_sal:,.0f}</div>
        <div class="kpi-sub">${total_usd:,.2f} USD equivalent</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-label">Reverted Salary Amount</div>
        <div class="kpi-value">{total_reverted:,.0f}</div>
        <div class="kpi-sub">Deducted from owner wallets</div>
    </div>
    <div class="kpi-card alert">
        <div class="kpi-label">Total Negative Deficit</div>
        <div class="kpi-value" style="color: #dc2626;">{total_minus:,.0f}</div>
        <div class="kpi-sub">Net minus balance created</div>
    </div>
</div>

<table class="data-table">
    <thead>
        <tr>
            <th class="center" style="width: 25px;">#</th>
            <th style="width: 140px;">Agency Name & ID</th>
            <th style="width: 55px;">Country</th>
            <th style="width: 130px;">Owner Details</th>
            <th class="num" style="width: 95px;">Original Salary</th>
            <th class="num" style="width: 95px;">Reverted Salary</th>
            <th class="num" style="width: 100px;">Diamonds Withdrawn</th>
            <th class="center" style="width: 110px;">Withdrawal Time</th>
            <th style="width: 170px;">Transaction ID / Method</th>
            <th class="num" style="width: 105px;">Amount Put in Minus</th>
            <th class="num" style="width: 95px;">Live DB Balance</th>
        </tr>
    </thead>
    <tbody>
"""

for i, (ag, tot_w) in enumerate(withdrawn_minus_agencies, 1):
    # Formulate transaction string
    txns = []
    methods = []
    times = []
    for w in ag['withdrawal_requests']:
        t = w.get('merchant_txn_id')
        status = w.get('withdrawal_status')
        status_badge = f"<span class='badge badge-approved'>Approved</span>" if status == 'approved' else f"<span class='badge badge-pending'>Pending</span>"
        if t and t.strip():
            txns.append(f"{t.strip()} {status_badge}")
        else:
            txns.append(f"REQ#{w['wr_id']} {status_badge}")
        m = w.get('payout_method_name') or 'Wallet'
        acc = w.get('user_account') or ''
        methods.append(f"<span class='method-tag'>{m} {acc}</span>")
        times.append(w['withdrawal_time'])
    
    for w in ag['withdrawal_records']:
        txns.append(f"REC#{w['wrec_id']} <span class='badge badge-approved'>Completed</span>")
        b = w.get('bank_name') or 'Manual'
        acc = w.get('account_number') or ''
        methods.append(f"<span class='method-tag'>{b} {acc}</span>")
        times.append(w['withdrawal_time'])
        
    times.sort()
    time_display = times[0] if len(times) == 1 else f"{times[0][:16]}<br><span style='color:#94a3b8;'>to {times[-1][11:16]}</span>"
    
    # Pick top 2 transactions if many to prevent cell explosion
    if len(txns) > 2:
        txn_display = f"{txns[0]}<br>{txns[1]}<br><span style='color:#64748b; font-size:8px;'>+ {len(txns)-2} more batches</span>"
    else:
        txn_display = "<br>".join(txns)
        
    method_display = methods[0] if methods else ""
    
    snap_minus = ag['balance_after_reversal_snapshot']
    curr_db = ag['current_balance_db']
    
    curr_db_display = f"{curr_db:,.0f}" if curr_db >= 0 else f"<span class='minus-text'>{curr_db:,.0f}</span>"
    
    html_content += f"""
        <tr>
            <td class="center font-bold">{i}</td>
            <td>
                <div class="agency-name">#{ag['agency_id']} {ag['agency_name']}</div>
            </td>
            <td>{ag['country']}</td>
            <td>
                <div class="owner-info font-bold">{ag['owner_name']}</div>
                <div class="agency-sub">UID: {ag['owner_user_id']} | ID: {ag['owner_unique_id'] or '—'}</div>
            </td>
            <td class="num font-bold">{ag['original_salary_diamonds']:,.0f}</td>
            <td class="num">{ag['reverted_salary_diamonds']:,.0f}</td>
            <td class="num withdrawn-text">{tot_w:,.0f}</td>
            <td class="center" style="font-size: 8.5px;">{time_display}</td>
            <td>
                <div style="margin-bottom: 2px;">{txn_display}</div>
                <div>{method_display}</div>
            </td>
            <td class="num minus-text">{snap_minus:,.0f}</td>
            <td class="num">{curr_db_display}</td>
        </tr>
    """

html_content += f"""
    </tbody>
    <tfoot>
        <tr class="footer-summary">
            <td colspan="4" style="text-align: right; text-transform: uppercase;">Totals ({len(withdrawn_minus_agencies)} Agencies):</td>
            <td class="num">{total_orig_sal:,.0f}</td>
            <td class="num">{total_reverted:,.0f}</td>
            <td class="num withdrawn-text">{total_withdrawn:,.0f}</td>
            <td colspan="2"></td>
            <td class="num minus-text">{total_minus:,.0f}</td>
            <td class="num"></td>
        </tr>
    </tfoot>
</table>

<div class="audit-notes">
    <h4>Audit Notes & Reconciliation Methodology</h4>
    <ul>
        <li><strong>Salary Dispatch (Oct 1, 15:38–15:40):</strong> Host salaries were credited to agency owners. Several owners quickly submitted withdrawal requests via JazzCash, EasyPaisa, or Google Pay.</li>
        <li><strong>Reversal (Oct 2, 08:35:26):</strong> Payouts were reversed on production. Because the withdrawn funds were already deducted from user wallets, the reversal forced their balances into <strong>negative (minus)</strong>, perfectly equal to the unrecovered deficit.</li>
        <li><strong>Agent Salary Subsequent Offset (Oct 2, 12:51):</strong> A few hours after the reversal, the regular Agent Salary payout was dispatched, which automatically offset/reduced the negative balance for these owners (reflected in the <em>Live DB Balance</em> column).</li>
        <li><strong>Pending Withdrawals:</strong> Agency #236 (Sahar, 80,000,000 diamonds) and Agency #1202 (Assiya, 4,000,000 diamonds) have requests in <em>Pending</em> status. If rejected in the admin panel, these amounts will automatically be credited back to clear their negative balance.</li>
    </ul>
</div>

</body>
</html>
"""

html_file = 'pre_reversal_withdrawal_report.html'
pdf_file = 'pre_reversal_withdrawal_report.pdf'

with open(html_file, 'w', encoding='utf-8') as f:
    f.write(html_content)

print(f"HTML report written to {html_file}")

# Convert to PDF via headless Edge
edge_path = r'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe'
cmd = [
    edge_path,
    '--headless',
    '--disable-gpu',
    '--no-pdf-header-footer',
    f'--print-to-pdf={os.path.abspath(pdf_file)}',
    os.path.abspath(html_file)
]

print("Converting HTML to PDF via Edge...")
res = subprocess.run(cmd, capture_output=True, text=True)

if os.path.exists(pdf_file) and os.path.getsize(pdf_file) > 0:
    print(f"SUCCESS: PDF report generated successfully at: {os.path.abspath(pdf_file)}")
    print(f"PDF Size: {os.path.getsize(pdf_file):,} bytes")
else:
    print(f"ERROR generating PDF: {res.stderr}")

