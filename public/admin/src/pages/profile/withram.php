<?php
session_start();
include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';

// Ensure logged in
if (!isset($_SESSION['user_id'])) {
  header('Location: ../../../login/');
  exit();
}

head();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Withdrawal - User</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: Arial, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            /* padding: 20px; */
        }
        .container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            border-radius: 10px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
            overflow: hidden;
        }
        .header {
            background: #4a5568;
            color: white;
            padding: 20px;
            text-align: center;
        }
        .balance-card {
            background: linear-gradient(135deg, #48bb78, #38a169);
            color: white;
            padding: 20px;
            margin: 20px;
            border-radius: 10px;
            text-align: center;
        }
        .form-section, .history-section {
            padding: 20px;
        }
        .form-group {
            margin-bottom: 15px;
        }
        label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
            color: #4a5568;
        }
        input, select {
            width: 100%;
            padding: 10px;
            border: 2px solid #e2e8f0;
            border-radius: 5px;
            font-size: 16px;
        }
        button {
            background: #4299e1;
            color: white;
            padding: 12px 30px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
            width: 100%;
        }
        button:hover {
            background: #3182ce;
        }
        .history-item {
            border: 1px solid #e2e8f0;
            padding: 15px;
            margin-bottom: 10px;
            border-radius: 5px;
        }
        .status-pending { color: #d69e2e; }
        .status-approved { color: #38a169; }
        .status-rejected { color: #e53e3e; }
        .tabs {
            display: flex;
            background: #f7fafc;
            border-bottom: 1px solid #e2e8f0;
        }
        .tab {
            padding: 15px 20px;
            cursor: pointer;
            border-bottom: 3px solid transparent;
        }
        .tab.active {
            border-bottom-color: #4299e1;
            color: #4299e1;
            font-weight: bold;
        }
        .tab-content {
            display: none;
        }
        .tab-content.active {
            display: block;
        }
        .message {
            padding: 10px;
            margin: 10px 0;
            border-radius: 5px;
            text-align: center;
        }
        .success { background: #c6f6d5; color: #2d3748; }
        .error { background: #fed7d7; color: #c53030; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Payment Withdrawal</h1>
            <p>Withdraw your diamond coins</p>
        </div>
        
        <div class="balance-card">
            <h2>Your Diamond Coins Balance</h2>
            <div id="balanceAmount" style="font-size: 2em; font-weight: bold;">Loading...</div>
        </div>
        
        <div class="tabs">
            <div class="tab active" onclick="switchTab('withdraw')">Withdraw</div>
            <div class="tab" onclick="switchTab('history')">History</div>
        </div>
        
        <div id="withdrawTab" class="tab-content active">
            <div class="form-section">
                <div id="message"></div>
                
                <div class="form-group">
                    <label for="amount">Amount (Diamond Coins)</label>
                    <input type="number" id="amount" placeholder="Enter amount to withdraw" min="1">
                </div>
                
                <div class="form-group">
                    <label for="paymentMonth">Payment Month</label>
                    <select id="paymentMonth">
                        <option value="">Select Month</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="paymentMethod">Payment Method</label>
                    <select id="paymentMethod">
                        <option value="">Select Payment Method</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="userAccount">Your Account Number/Details</label>
                    <input type="text" id="userAccount" placeholder="Enter your account number or details">
                </div>
                
                <button onclick="submitWithdrawal()">Submit Withdrawal Request</button>
            </div>
        </div>
        
        <div id="historyTab" class="tab-content">
            <div class="history-section">
                <h3>Withdrawal History</h3>
                <div id="historyList"></div>
            </div>
        </div>
    </div>

    <script>
        const USER_ID = 66; // Replace with actual user ID from session
        
        // Load initial data
        document.addEventListener('DOMContentLoaded', function() {
            loadBalance();
            loadPaymentMethods();
            loadPaymentMonths();
            loadHistory();
        });
        
        function switchTab(tabName) {
            document.querySelectorAll('.tab').forEach(tab => tab.classList.remove('active'));
            document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
            
            document.querySelector(`.tab:nth-child(${tabName === 'withdraw' ? 1 : 2})`).classList.add('active');
            document.getElementById(tabName + 'Tab').classList.add('active');
        }
        
        function loadBalance() {
            fetch('https://swanstarvoice.online/payment_manager_user.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'get_balance', user_id: USER_ID })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    document.getElementById('balanceAmount').textContent = data.balance;
                }
            });
        }
        
        function loadPaymentMethods() {
            fetch('https://swanstarvoice.online/payment_manager_user.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'get_payment_methods', user_id: USER_ID })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const select = document.getElementById('paymentMethod');
                    data.methods.forEach(method => {
                        const option = document.createElement('option');
                        option.value = method.id;
                        option.textContent = `${method.name} - ${method.account_number}`;
                        select.appendChild(option);
                    });
                }
            });
        }
        
        function loadPaymentMonths() {
            fetch('https://swanstarvoice.online/payment_manager_user.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'get_payment_months', user_id: USER_ID })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const select = document.getElementById('paymentMonth');
                    data.months.forEach(month => {
                        const option = document.createElement('option');
                        option.value = month.value;
                        option.textContent = month.label;
                        select.appendChild(option);
                    });
                }
            });
        }
        
        function submitWithdrawal() {
            const amount = document.getElementById('amount').value;
            const paymentMonth = document.getElementById('paymentMonth').value;
            const paymentMethod = document.getElementById('paymentMethod').value;
            const userAccount = document.getElementById('userAccount').value;
            
            if (!amount || !paymentMonth || !paymentMethod || !userAccount) {
                showMessage('Please fill all fields', 'error');
                return;
            }
            
            fetch('https://swanstarvoice.online/payment_manager_user.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'submit_withdrawal',
                    user_id: USER_ID,
                    amount: parseFloat(amount),
                    payment_method_id: parseInt(paymentMethod),
                    payment_month: paymentMonth,
                    user_account: userAccount
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showMessage(data.message, 'success');
                    document.getElementById('amount').value = '';
                    document.getElementById('userAccount').value = '';
                    loadBalance();
                    loadHistory();
                } else {
                    showMessage(data.message, 'error');
                }
            });
        }
        
        function loadHistory() {
            fetch('https://swanstarvoice.online/payment_manager_user.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'get_history', user_id: USER_ID })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const historyList = document.getElementById('historyList');
                    historyList.innerHTML = '';
                    
                    if (data.history.length === 0) {
                        historyList.innerHTML = '<p>No withdrawal history found.</p>';
                        return;
                    }
                    
                    data.history.forEach(item => {
                        const historyItem = document.createElement('div');
                        historyItem.className = 'history-item';
                        historyItem.innerHTML = `
                            <div style="display: flex; justify-content: space-between;">
                                <strong>Amount: ${item.amount} Diamonds</strong>
                                <span class="status-${item.status}">${item.status.toUpperCase()}</span>
                            </div>
                            <div>Method: ${item.payment_method_name}</div>
                            <div>Month: ${item.payment_month}</div>
                            <div>Date: ${new Date(item.created_at).toLocaleDateString()}</div>
                            ${item.admin_notes ? `<div>Notes: ${item.admin_notes}</div>` : ''}
                        `;
                        historyList.appendChild(historyItem);
                    });
                }
            });
        }
        
        function showMessage(message, type) {
            const messageDiv = document.getElementById('message');
            messageDiv.textContent = message;
            messageDiv.className = `message ${type}`;
            messageDiv.style.display = 'block';
            
            setTimeout(() => {
                messageDiv.style.display = 'none';
            }, 5000);
        }
    </script>
</body>
</html>



<?php
foot();
?>