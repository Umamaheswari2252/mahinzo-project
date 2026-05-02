<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Multi-Payment Handler - Mahinzo</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Times New Roman', Times, serif;
            background: #f5f5f5;
            color: #333;
        }

        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            max-width: 1400px;
            margin: 0 auto;
        }

        .header h1 {
            font-size: 28px;
            font-weight: 600;
            margin-bottom: 5px;
        }

        .header p {
            opacity: 0.95;
            font-size: 14px;
        }

        .back-btn {
            background: rgba(255,255,255,0.2);
            color: white;
            padding: 12px 24px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s;
        }

        .back-btn:hover {
            background: rgba(255,255,255,0.3);
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 30px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            border-left: 4px solid #667eea;
        }

        .stat-card h3 {
            font-size: 32px;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .stat-card p {
            font-size: 14px;
            color: #666;
        }

        .content-box {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 20px;
        }

        .payment-card {
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 15px;
            transition: all 0.3s;
        }

        .payment-card:hover {
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }

        .payment-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .payment-info h4 {
            font-size: 16px;
            color: #111827;
            margin-bottom: 5px;
        }

        .payment-info p {
            font-size: 13px;
            color: #6b7280;
        }

        .payment-badge {
            padding: 6px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
            background: #dbeafe;
            color: #1e40af;
        }

        .payment-breakdown {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            padding: 15px;
            background: #f9fafb;
            border-radius: 8px;
            margin-bottom: 15px;
        }

        .breakdown-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px;
            background: white;
            border-radius: 6px;
            border-left: 3px solid #667eea;
        }

        .breakdown-label {
            font-size: 13px;
            color: #6b7280;
        }

        .breakdown-value {
            font-size: 16px;
            font-weight: 600;
            color: #111827;
        }

        .filters-section {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }

        .filter-group label {
            font-size: 13px;
            font-weight: 500;
            color: #555;
            margin-bottom: 5px;
            display: block;
        }

        .filter-group input,
        .filter-group select {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 14px;
            font-family: 'Times New Roman', Times, serif;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            font-family: 'Times New Roman', Times, serif;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .btn:hover {
            opacity: 0.9;
            transform: translateY(-1px);
        }

        .loading {
            text-align: center;
            padding: 40px;
            color: #9ca3af;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <div>
                <h1>💰 Multi-Payment Handler</h1>
                <p>Manage split payments - Wallet+COD, Advance+Balance, Gift Card combinations</p>
            </div>
            <a href="dashboard.php" class="back-btn">← Back to Dashboard</a>
        </div>
    </div>

    <div class="container">
        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <h3 id="total-split-payments">0</h3>
                <p>Total Split Payments</p>
            </div>
            <div class="stat-card">
                <h3 id="wallet-cod-count">0</h3>
                <p>Wallet + COD</p>
            </div>
            <div class="stat-card">
                <h3 id="partial-paid-count">0</h3>
                <p>Partially Paid</p>
            </div>
            <div class="stat-card">
                <h3 id="pending-balance">₹0</h3>
                <p>Pending Balance</p>
            </div>
        </div>

        <!-- Filters -->
        <div class="content-box">
            <div class="filters-section">
                <div class="filter-group">
                    <label>Payment Type</label>
                    <select id="payment-type-filter">
                        <option value="">All Types</option>
                        <option value="wallet_cod">Wallet + COD</option>
                        <option value="advance_balance">Advance + Balance</option>
                        <option value="giftcard_online">Gift Card + Online</option>
                        <option value="multiple">Multiple Methods</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Status</label>
                    <select id="status-filter">
                        <option value="">All Status</option>
                        <option value="fully_paid">Fully Paid</option>
                        <option value="partially_paid">Partially Paid</option>
                        <option value="balance_due">Balance Due</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Search</label>
                    <input type="text" id="search-input" placeholder="Order #, Customer name...">
                </div>
            </div>
            <button class="btn btn-primary" onclick="loadMultiPayments()">🔍 Apply Filters</button>
        </div>

        <!-- Multi-Payment Orders List -->
        <div id="payments-container">
            <div class="loading">Loading multi-payment orders...</div>
        </div>
    </div>

    <script>
        let allPayments = [];

        document.addEventListener('DOMContentLoaded', function() {
            loadMultiPayments();
        });

        async function loadMultiPayments() {
            try {
                const response = await fetch('fetch_multi_payments.php');
                const data = await response.json();
                
                if (data.success) {
                    allPayments = data.payments;
                    updateStats(data.stats);
                    renderPayments();
                } else {
                    document.getElementById('payments-container').innerHTML = `
                        <div class="content-box" style="text-align: center; color: #9ca3af; padding: 60px;">
                            <h3>No multi-payment orders found</h3>
                            <p>Orders with split payments will appear here</p>
                        </div>
                    `;
                }
            } catch (error) {
                console.error('Error loading multi-payments:', error);
            }
        }

        function updateStats(stats) {
            document.getElementById('total-split-payments').textContent = stats.total;
            document.getElementById('wallet-cod-count').textContent = stats.wallet_cod;
            document.getElementById('partial-paid-count').textContent = stats.partial;
            document.getElementById('pending-balance').textContent = '₹' + parseFloat(stats.pending_balance).toLocaleString('en-IN');
        }

        function renderPayments() {
            const container = document.getElementById('payments-container');
            const search = document.getElementById('search-input').value.toLowerCase();
            const typeFilter = document.getElementById('payment-type-filter').value;
            const statusFilter = document.getElementById('status-filter').value;
            
            let filtered = allPayments.filter(payment => {
                if (search && !payment.order_number.toLowerCase().includes(search) && !payment.customer_name.toLowerCase().includes(search)) return false;
                if (typeFilter && payment.payment_type !== typeFilter) return false;
                if (statusFilter && payment.payment_status !== statusFilter) return false;
                return true;
            });
            
            if (filtered.length === 0) {
                container.innerHTML = `
                    <div class="content-box" style="text-align: center; color: #9ca3af; padding: 60px;">
                        <h3>No orders found</h3>
                        <p>Try adjusting your filters</p>
                    </div>
                `;
                return;
            }
            
            container.innerHTML = filtered.map(payment => {
                const methods = JSON.parse(payment.payment_methods);
                return `
                    <div class="payment-card">
                        <div class="payment-header">
                            <div class="payment-info">
                                <h4>Order #${payment.order_number}</h4>
                                <p>${payment.customer_name} • ${formatDate(payment.created_at)}</p>
                            </div>
                            <span class="payment-badge">${payment.payment_type.replace('_', ' ').toUpperCase()}</span>
                        </div>
                        <div class="payment-breakdown">
                            ${methods.map(method => `
                                <div class="breakdown-item">
                                    <div>
                                        <div class="breakdown-label">${method.method}</div>
                                        <div style="font-size: 11px; color: #9ca3af;">${method.transaction_id || 'N/A'}</div>
                                    </div>
                                    <div class="breakdown-value">₹${parseFloat(method.amount).toLocaleString('en-IN')}</div>
                                </div>
                            `).join('')}
                            <div class="breakdown-item" style="border-left-color: ${payment.balance_due > 0 ? '#ef4444' : '#10b981'};">
                                <div class="breakdown-label">Balance Due</div>
                                <div class="breakdown-value">₹${parseFloat(payment.balance_due).toLocaleString('en-IN')}</div>
                            </div>
                        </div>
                        <div style="display: flex; justify-content: space-between; align-items: center; padding-top: 10px; border-top: 1px solid #e5e7eb;">
                            <div>
                                <strong>Total: ₹${parseFloat(payment.total_amount).toLocaleString('en-IN')}</strong>
                                <span style="margin-left: 15px; color: #6b7280;">Paid: ₹${parseFloat(payment.paid_amount).toLocaleString('en-IN')}</span>
                            </div>
                            <button class="btn btn-primary" onclick="viewOrderDetails(${payment.order_id})" style="padding: 6px 12px; font-size: 12px;">View Order</button>
                        </div>
                    </div>
                `;
            }).join('');
        }

        function viewOrderDetails(orderId) {
            window.open('../order_management/order_view.php?id=' + orderId, '_blank');
        }

        function formatDate(dateString) {
            const date = new Date(dateString);
            return date.toLocaleDateString('en-IN', { 
                year: 'numeric', 
                month: 'short', 
                day: 'numeric'
            });
        }
    </script>
</body>
</html>
