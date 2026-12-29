<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

include_once __DIR__ . '/../../config.php';
include_once __DIR__ . '/../../function.php';
require_once __DIR__ . '/../../../../wealth_level_helper.php';

head();
?>

<style>
        body {
            background-color: #f5f7fb;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        .card-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 12px 12px 0 0 !important;
            padding: 20px;
        }
        .form-label {
            font-weight: 600;
            color: #495057;
            margin-bottom: 8px;
        }
        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            padding: 10px 30px;
            font-weight: 600;
        }
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.4);
        }
        .info-box {
            background: #e7f3ff;
            border-left: 4px solid #2196F3;
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }
        .level-badge {
            display: inline-block;
            padding: 5px 15px;
            border-radius: 20px;
            font-weight: bold;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        .user-info-card {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 15px;
            margin-top: 15px;
        }
    </style>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <title>Wealth Level Management</title>
</head>
<body>
    <div class="container-fluid py-4">
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h4 class="mb-0">
                            <i class="fas fa-trophy me-2"></i>Wealth Level Management
                        </h4>
                        <p class="mb-0 mt-2" style="opacity: 0.9;">Give wealth level to users and distribute remaining coins</p>
                    </div>
                    <div class="card-body">
                        <div class="info-box">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>How it works:</strong> When you give a level to a user, the system calculates how many gold coins are needed to reach that level. 
                            The remaining coins (difference between required and current) will be sent as gold coins to the receiver.
                        </div>

                        <form id="giveLevelForm">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="sender_id" class="form-label">
                                        <i class="fas fa-user me-2"></i>Sender ID (User who receives the level)
                                    </label>
                                    <input type="number" class="form-control" id="sender_id" name="sender_id" required 
                                           placeholder="Enter user ID who will receive the level">
                                    <div id="senderInfo" class="user-info-card mt-2" style="display: none;"></div>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label for="receiver_id" class="form-label">
                                        <i class="fas fa-user-friends me-2"></i>Receiver ID (User who receives remaining coins)
                                    </label>
                                    <input type="number" class="form-control" id="receiver_id" name="receiver_id" required 
                                           placeholder="Enter user ID who will receive remaining coins">
                                    <div id="receiverInfo" class="user-info-card mt-2" style="display: none;"></div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="target_level" class="form-label">
                                        <i class="fas fa-level-up-alt me-2"></i>Target Level (1-100)
                                    </label>
                                    <input type="number" class="form-control" id="target_level" name="target_level" 
                                           min="1" max="100" required placeholder="Enter level (1-100)">
                                    <small class="text-muted">Level to assign to the sender</small>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">
                                        <i class="fas fa-calculator me-2"></i>Calculation Preview
                                    </label>
                                    <div id="calculationPreview" class="user-info-card">
                                        <p class="mb-1"><strong>Current Status:</strong> <span id="currentStatus">-</span></p>
                                        <p class="mb-1"><strong>Required Wealth:</strong> <span id="requiredWealth">-</span></p>
                                        <p class="mb-1"><strong>Remaining Coins:</strong> <span id="remainingCoins">-</span></p>
                                    </div>
                                </div>
                            </div>

                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-primary btn-lg">
                                    <i class="fas fa-gift me-2"></i>Give Level & Distribute Coins
                                </button>
                            </div>
                        </form>

                        <div id="resultMessage" class="mt-4" style="display: none;"></div>
                    </div>
                </div>

                <!-- Level Table Reference -->
                <div class="card">
                    <div class="card-header" style="background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);">
                        <h5 class="mb-0">
                            <i class="fas fa-table me-2"></i>Wealth Level Reference Table
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive" style="max-height: 500px; overflow-y: auto;">
                            <table class="table table-striped table-hover">
                                <thead class="table-dark sticky-top">
                                    <tr>
                                        <th>Level</th>
                                        <th>Total Wealth Required</th>
                                        <th>Next Level Required</th>
                                    </tr>
                                </thead>
                                <tbody id="levelTableBody">
                                    <!-- Will be populated by JavaScript -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Load level table
        const levelTable = <?php echo json_encode(getWealthLevelTable()); ?>;
        const tableBody = document.getElementById('levelTableBody');
        levelTable.forEach(level => {
            const row = document.createElement('tr');
            row.innerHTML = `
                <td><span class="level-badge">Lv.${level.level}</span></td>
                <td>${level.total_wealth.toLocaleString()}</td>
                <td>${level.next_required.toLocaleString()}</td>
            `;
            tableBody.appendChild(row);
        });

        // Fetch user info
        async function fetchUserInfo(userId, type) {
            if (!userId || userId <= 0) {
                document.getElementById(type + 'Info').style.display = 'none';
                return;
            }

            try {
                const response = await fetch(`/admin/src/pages/profile/get_user_info.php?user_id=${userId}`);
                const data = await response.json();
                
                if (data.status === 'success') {
                    const user = data.user;
                    const infoDiv = document.getElementById(type + 'Info');
                    infoDiv.innerHTML = `
                        <strong>${user.name || user.username || 'User ' + userId}</strong><br>
                        <small>Email: ${user.email || 'N/A'} | Level: ${user.wealth_level || 1}</small>
                    `;
                    infoDiv.style.display = 'block';
                } else {
                    document.getElementById(type + 'Info').style.display = 'none';
                }
            } catch (error) {
                console.error('Error fetching user info:', error);
            }
        }

        // Calculate preview
        async function calculatePreview() {
            const senderId = document.getElementById('sender_id').value;
            const targetLevel = document.getElementById('target_level').value;

            if (!senderId || !targetLevel) {
                return;
            }

            try {
                const response = await fetch('/admin/src/pages/profile/calculate_level_preview.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `sender_id=${senderId}&target_level=${targetLevel}`
                });
                const data = await response.json();
                
                if (data.status === 'success') {
                    // Show database level, but note if it differs from calculated level
                    let levelText = `Level ${data.current_level}`;
                    if (data.calculated_level && data.calculated_level !== data.current_level) {
                        levelText += ` (Calculated: ${data.calculated_level} based on coins)`;
                    }
                    document.getElementById('currentStatus').textContent = 
                        `${levelText} (${data.current_wealth.toLocaleString()} coins sent)`;
                    document.getElementById('requiredWealth').textContent = 
                        data.required_wealth.toLocaleString() + ' coins';
                    document.getElementById('remainingCoins').textContent = 
                        data.remaining_coins.toLocaleString() + ' gold coins';
                }
            } catch (error) {
                console.error('Error calculating preview:', error);
            }
        }

        // Event listeners
        document.getElementById('sender_id').addEventListener('blur', function() {
            fetchUserInfo(this.value, 'sender');
            calculatePreview();
        });

        document.getElementById('receiver_id').addEventListener('blur', function() {
            fetchUserInfo(this.value, 'receiver');
        });

        document.getElementById('target_level').addEventListener('input', calculatePreview);

        // Form submission
        document.getElementById('giveLevelForm').addEventListener('submit', async function(e) {
            e.preventDefault();

            const formData = new FormData(this);
            const submitBtn = this.querySelector('button[type="submit"]');
            const resultDiv = document.getElementById('resultMessage');

            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Processing...';
            resultDiv.style.display = 'none';

            try {
                const response = await fetch('/admin/src/pages/profile/give_wealth_level_api.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (data.status === 'success') {
                    resultDiv.className = 'alert alert-success';
                    resultDiv.innerHTML = `
                        <h5><i class="fas fa-check-circle me-2"></i>Success!</h5>
                        <p><strong>Level Updated:</strong> User ${data.sender_id} is now Level ${data.new_level}</p>
                        <p><strong>Coins Distributed:</strong> ${data.remaining_coins.toLocaleString()} gold coins sent to User ${data.receiver_id}</p>
                        <p><strong>Receiver Balance:</strong> ${data.receiver_balance.gold_coins} gold coins</p>
                    `;
                    this.reset();
                    document.getElementById('senderInfo').style.display = 'none';
                    document.getElementById('receiverInfo').style.display = 'none';
                    document.getElementById('calculationPreview').innerHTML = '<p class="mb-0">-</p>';
                } else {
                    resultDiv.className = 'alert alert-danger';
                    resultDiv.innerHTML = `
                        <h5><i class="fas fa-exclamation-circle me-2"></i>Error</h5>
                        <p>${data.message}</p>
                    `;
                }
            } catch (error) {
                resultDiv.className = 'alert alert-danger';
                resultDiv.innerHTML = `
                    <h5><i class="fas fa-exclamation-circle me-2"></i>Error</h5>
                    <p>Failed to process request: ${error.message}</p>
                `;
            } finally {
                resultDiv.style.display = 'block';
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="fas fa-gift me-2"></i>Give Level & Distribute Coins';
            }
        });
    </script>

<?php foot(); ?>
