import json
import os
import subprocess
import sys
from datetime import datetime

# Load data
with open('scratch/lost_coins_data.json', 'r', encoding='utf-8') as f:
    raw_text = f.read()

# Strip any SSH banner if present
json_start = raw_text.find('{')
json_end = raw_text.rfind('}') + 1
data = json.loads(raw_text[json_start:json_end])

# Filter out the test probe event
clean_users = []
for u in data['users']:
    filtered_events = [e for e in u['events'] if not e['order_id'].startswith('test_win_probe_')]
    if not filtered_events:
        continue
    u['events'] = filtered_events
    u['total_lost_coins'] = sum(e['amount'] for e in filtered_events)
    u['recovered_wallet_coins'] = u['current_wallet_coins'] + u['total_lost_coins']
    clean_users.append(u)

total_before = sum(u['current_wallet_coins'] for u in clean_users)
total_lost = sum(u['total_lost_coins'] for u in clean_users)
total_after = sum(u['recovered_wallet_coins'] for u in clean_users)
total_rounds = sum(len(u['events']) for u in clean_users)

report_title = "BigStar - User Coin Recovery Record"
report_subtitle = "Users who lost game winnings (Last 4–5 Days: Oct 10 – Oct 14, 2026)"

# Build simple table HTML
user_rows_html = ""
for idx, u in enumerate(clean_users, 1):
    games = ", ".join(sorted(list(set(e.get('game_name', 'Game') for e in u['events']))))
    user_rows_html += f"""
    <tr>
        <td style="text-align: center; font-weight: 600;">{idx}</td>
        <td style="font-weight: 700; color: #1e293b;">{u['user_id']}</td>
        <td>{u['name']}</td>
        <td>{games}</td>
        <td style="text-align: center;">{len(u['events'])}</td>
        <td style="text-align: right; font-family: monospace; font-size: 13px;">{u['current_wallet_coins']:,}</td>
        <td style="text-align: right; font-family: monospace; font-size: 13px; font-weight: 700; color: #dc2626;">+{u['total_lost_coins']:,}</td>
        <td style="text-align: right; font-family: monospace; font-size: 13px; font-weight: 700; color: #15803d;">{u['recovered_wallet_coins']:,}</td>
    </tr>
    """

# Detailed events breakdown table
detail_rows_html = ""
row_num = 1
for u in clean_users:
    for e in u['events']:
        detail_rows_html += f"""
        <tr>
            <td style="text-align: center;">{row_num}</td>
            <td style="white-space: nowrap;">{e.get('timestamp', '')}</td>
            <td style="font-weight: 600;">{u['user_id']}</td>
            <td>{u['name']}</td>
            <td>{e.get('game_name', 'Game')}</td>
            <td style="font-family: monospace; font-size: 10px; color: #64748b;">{e['order_id']}</td>
            <td style="text-align: right; font-family: monospace; font-weight: 700; color: #dc2626;">+{e['amount']:,}</td>
        </tr>
        """
        row_num += 1

html = f"""<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>{report_title}</title>
<style>
    @page {{
        size: A4 portrait;
        margin: 12mm 14mm 12mm 14mm;
    }}
    * {{
        box-sizing: border-box;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }}
    body {{
        font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Arial, sans-serif;
        color: #1e293b;
        background: #ffffff;
        margin: 0;
        padding: 0;
        font-size: 12px;
        line-height: 1.4;
    }}
    .header {{
        border-bottom: 2px solid #0f172a;
        padding-bottom: 10px;
        margin-bottom: 18px;
        display: flex;
        justify-content: space-between;
        align-items: flex-end;
    }}
    .header h1 {{
        margin: 0 0 4px 0;
        font-size: 20px;
        font-weight: 800;
        color: #0f172a;
        letter-spacing: -0.3px;
    }}
    .header p {{
        margin: 0;
        font-size: 12px;
        color: #64748b;
    }}
    .header-right {{
        text-align: right;
        font-size: 11px;
        color: #64748b;
    }}
    .section-title {{
        font-size: 13px;
        font-weight: 700;
        color: #0f172a;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin: 16px 0 8px 0;
    }}
    table {{
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 20px;
    }}
    th {{
        background-color: #f1f5f9;
        color: #334155;
        font-weight: 700;
        font-size: 11px;
        text-transform: uppercase;
        letter-spacing: 0.3px;
        border: 1px solid #cbd5e1;
        padding: 8px 10px;
        text-align: left;
    }}
    td {{
        border: 1px solid #e2e8f0;
        padding: 7px 10px;
        font-size: 11.5px;
    }}
    tr:nth-child(even) td {{
        background-color: #f8fafc;
    }}
    .total-row td {{
        background-color: #e2e8f0 !important;
        font-weight: 800;
        border-top: 2px solid #94a3b8;
        padding: 9px 10px;
        font-size: 12px;
    }}
    .footer {{
        margin-top: 24px;
        padding-top: 10px;
        border-top: 1px solid #e2e8f0;
        font-size: 10px;
        color: #94a3b8;
        display: flex;
        justify-content: space-between;
    }}
</style>
</head>
<body>

<div class="header">
    <div>
        <h1>{report_title}</h1>
        <p>{report_subtitle}</p>
    </div>
    <div class="header-right">
        <div><strong>Audit Date:</strong> Oct 14, 2026</div>
        <div><strong>Status:</strong> <span style="color: #15803d; font-weight: 700;">Recovered (Completed)</span></div>
    </div>
</div>

<div class="section-title">1. User Wallet Balance Summary (Before vs. After Recovery)</div>
<table>
    <thead>
        <tr>
            <th style="width: 35px; text-align: center;">#</th>
            <th style="width: 90px;">User ID</th>
            <th>User Name</th>
            <th style="width: 100px;">Game</th>
            <th style="width: 60px; text-align: center;">Rounds</th>
            <th style="text-align: right; width: 125px;">Before Wallet</th>
            <th style="text-align: right; width: 135px;">Recovered Coins</th>
            <th style="text-align: right; width: 135px;">After Wallet</th>
        </tr>
    </thead>
    <tbody>
        {user_rows_html}
        <tr class="total-row">
            <td colspan="4" style="text-align: right;">TOTAL:</td>
            <td style="text-align: center;">{total_rounds}</td>
            <td style="text-align: right; font-family: monospace;">{total_before:,}</td>
            <td style="text-align: right; font-family: monospace; color: #dc2626;">+{total_lost:,}</td>
            <td style="text-align: right; font-family: monospace; color: #15803d;">{total_after:,}</td>
        </tr>
    </tbody>
</table>

<div class="section-title">2. Uncredited Winnings Breakdown (Individual Rounds)</div>
<table>
    <thead>
        <tr>
            <th style="width: 30px; text-align: center;">#</th>
            <th style="width: 125px;">Date & Time (UTC)</th>
            <th style="width: 80px;">User ID</th>
            <th style="width: 130px;">User Name</th>
            <th style="width: 90px;">Game</th>
            <th>Order Number</th>
            <th style="text-align: right; width: 110px;">Uncredited Coins</th>
        </tr>
    </thead>
    <tbody>
        {detail_rows_html}
        <tr class="total-row">
            <td colspan="6" style="text-align: right;">TOTAL UNCREDITED COINS:</td>
            <td style="text-align: right; font-family: monospace; color: #dc2626;">+{total_lost:,}</td>
        </tr>
    </tbody>
</table>

<div class="footer">
    <div>BigStar Internal Audit & Recovery Record</div>
    <div>Generated: 2026-10-14 | All amounts in BigStar Coins</div>
</div>

</body>
</html>
"""

os.makedirs('public/reports', exist_ok=True)
html_path = 'public/reports/Game_Issue_Coin_Recovery_Report_2026_10_14.html'
pdf_path = os.path.abspath('public/reports/Game_Issue_Coin_Recovery_Report_2026_10_14.pdf')

with open(html_path, 'w', encoding='utf-8') as f:
    f.write(html)
print(f"HTML written to {html_path}")

chrome_path = "/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
cmd = [
    chrome_path,
    "--headless=new",
    "--disable-gpu",
    "--no-pdf-header-footer",
    f"--print-to-pdf={pdf_path}",
    os.path.abspath(html_path)
]

print("Rendering PDF via Google Chrome headless...")
res = subprocess.run(cmd, capture_output=True, text=True)
if res.returncode == 0:
    print(f"SUCCESS: PDF generated at: {pdf_path}")
    print(f"PDF Size: {os.path.getsize(pdf_path):,} bytes")
else:
    print("Chrome Error:", res.stderr)
    sys.exit(1)
