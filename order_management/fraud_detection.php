<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fraud Detection - Mahinzo</title>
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
            gap: 20px;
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
            white-space: nowrap;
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

        .stat-card.high-risk { border-left-color: #ef4444; }
        .stat-card.medium-risk { border-left-color: #f59e0b; }
        .stat-card.flagged { border-left-color: #8b5cf6; }
        .stat-card.blocked { border-left-color: #dc2626; }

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

        .risk-card {
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 15px;
            transition: all 0.3s;
        }

        .risk-card:hover {
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }

        .risk-card.high {
            border-left: 4px solid #ef4444;
            background: #fef2f2;
        }

        .risk-card.medium {
            border-left: 4px solid #f59e0b;
            background: #fffbeb;
        }

        .risk-card.low {
            border-left: 4px solid #10b981;
            background: #f0fdf4;
        }

        .risk-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 15px;
        }

        .risk-info h4 {
            font-size: 16px;
            color: #111827;
            margin-bottom: 5px;
        }

        .risk-info p {
            font-size: 13px;
            color: #6b7280;
        }

        .risk-badge {
            padding: 6px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }

        .risk-badge.high { background: #fee2e2; color: #991b1b; }
        .risk-badge.medium { background: #fef3c7; color: #92400e; }
        .risk-badge.low { background: #d1fae5; color: #065f46; }

        .risk-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
            margin-bottom: 15px;
        }

        .detail-item {
            font-size: 14px;
        }

        .detail-label {
            color: #6b7280;
            font-size: 12px;
        }

        .detail-value {
            font-weight: 600;
            color: #111827;
        }

        .risk-flags {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 15px;
        }

        .flag {
            padding: 4px 10px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 500;
            background: #fef3c7;
            color: #92400e;
        }

        .risk-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .action-btn {
            padding: 6px 12px;
            font-size: 12px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-family: 'Times New Roman', Times, serif;
        }

        .btn-approve {
            background: #10b981;
            color: white;
        }

        .btn-block {
            background: #ef4444;
            color: white;
        }

        .btn-review {
            background: #667eea;
            color: white;
        }

        .loading,
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #9ca3af;
        }

        .tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            border-bottom: 2px solid #e5e7eb;
            flex-wrap: wrap;
        }

        .tab {
            padding: 12px 24px;
            background: transparent;
            border: none;
            font-size: 14px;
            font-weight: 500;
            color: #6b7280;
            cursor: pointer;
            border-bottom: 3px solid transparent;
            transition: all 0.3s;
            font-family: 'Times New Roman', Times, serif;
        }

        .tab.active {
            color: #667eea;
            border-bottom-color: #667eea;
        }

        @media (max-width: 768px) {
            .header-content {
                flex-direction: column;
                align-items: flex-start;
            }

            .container {
                padding: 20px;
            }

            .risk-header {
                flex-direction: column;
                align-items: flex-start;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <div>
                <h1>Fraud Detection & Risk Management</h1>
                <p>Monitor suspicious orders, review flagged customers, and block risky activity.</p>
            </div>
            <a href="dashboard.php" class="back-btn">Back to Dashboard</a>
        </div>
    </div>

    <div class="container">
        <div class="stats-grid">
            <div class="stat-card high-risk">
                <h3 id="high-risk-count">0</h3>
                <p>High Risk Orders</p>
            </div>
            <div class="stat-card medium-risk">
                <h3 id="medium-risk-count">0</h3>
                <p>Medium Risk Orders</p>
            </div>
            <div class="stat-card flagged">
                <h3 id="flagged-count">0</h3>
                <p>Pending Review</p>
            </div>
            <div class="stat-card blocked">
                <h3 id="blocked-count">0</h3>
                <p>Blocked Customers</p>
            </div>
        </div>

        <div class="content-box">
            <div class="filters-section">
                <div class="filter-group">
                    <label for="risk-filter">Risk Level</label>
                    <select id="risk-filter">
                        <option value="">All Risk Levels</option>
                        <option value="high">High Risk</option>
                        <option value="medium">Medium Risk</option>
                        <option value="low">Low Risk</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label for="status-filter">Status</label>
                    <select id="status-filter">
                        <option value="">All Status</option>
                        <option value="pending_review">Pending Review</option>
                        <option value="approved">Approved</option>
                        <option value="blocked">Blocked</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label for="search-input">Search</label>
                    <input type="text" id="search-input" placeholder="Order number or customer name">
                </div>
            </div>
            <button class="btn btn-primary" onclick="loadRiskOrders()">Apply Filters</button>
        </div>

        <div class="tabs">
            <button class="tab active" onclick="switchTab('all', event)">All Risk Orders</button>
            <button class="tab" onclick="switchTab('high', event)">High Risk</button>
            <button class="tab" onclick="switchTab('review', event)">Pending Review</button>
            <button class="tab" onclick="switchTab('blocked', event)">Blocked</button>
        </div>

        <div id="risk-orders-container">
            <div class="loading">Loading risk analysis...</div>
        </div>
    </div>

    <script>
        let allRiskOrders = [];
        let currentTab = 'all';

        document.addEventListener('DOMContentLoaded', function () {
            loadRiskOrders();
        });

        async function loadRiskOrders() {
            try {
                const response = await fetch('fetch_risk_orders.php');
                const data = await response.json();

                if (!data.success) {
                    throw new Error(data.message || 'Failed to load fraud detection data');
                }

                allRiskOrders = Array.isArray(data.orders) ? data.orders : [];
                updateStats(data.stats || {});
                renderRiskOrders();
            } catch (error) {
                console.error('Error loading risk orders:', error);
                document.getElementById('risk-orders-container').innerHTML = `
                    <div class="empty-state">
                        <h3>Unable to load risk orders</h3>
                        <p>${escapeHtml(error.message)}</p>
                    </div>
                `;
            }
        }

        function updateStats(stats) {
            document.getElementById('high-risk-count').textContent = stats.high_risk || 0;
            document.getElementById('medium-risk-count').textContent = stats.medium_risk || 0;
            document.getElementById('flagged-count').textContent = stats.flagged || 0;
            document.getElementById('blocked-count').textContent = stats.blocked || 0;
        }

        function renderRiskOrders() {
            const container = document.getElementById('risk-orders-container');
            const search = (document.getElementById('search-input').value || '').trim().toLowerCase();
            const riskFilter = document.getElementById('risk-filter').value;
            const statusFilter = document.getElementById('status-filter').value;

            const filtered = allRiskOrders.filter((order) => {
                const orderNumber = String(order.order_number || '').toLowerCase();
                const customerName = String(order.customer_name || '').toLowerCase();

                if (currentTab === 'high' && order.risk_level !== 'high') return false;
                if (currentTab === 'review' && order.status !== 'pending_review') return false;
                if (currentTab === 'blocked' && order.status !== 'blocked') return false;
                if (search && !orderNumber.includes(search) && !customerName.includes(search)) return false;
                if (riskFilter && order.risk_level !== riskFilter) return false;
                if (statusFilter && order.status !== statusFilter) return false;

                return true;
            });

            if (filtered.length === 0) {
                container.innerHTML = `
                    <div class="empty-state">
                        <h3>No risk orders found</h3>
                        <p>Current filters did not match any flagged orders.</p>
                    </div>
                `;
                return;
            }

            container.innerHTML = filtered.map((order) => {
                const flags = Array.isArray(order.risk_flags) && order.risk_flags.length > 0
                    ? order.risk_flags
                    : ['Manual review recommended'];
                const customerLine = [order.customer_name || 'Customer', order.customer_phone || '']
                    .filter(Boolean)
                    .join(' • ');
                const amount = Number(order.total_amount || 0);
                const showReviewActions = order.status === 'pending_review';

                return `
                    <div class="risk-card ${escapeHtml(order.risk_level || 'low')}">
                        <div class="risk-header">
                            <div class="risk-info">
                                <h4>Order #${escapeHtml(order.order_number || String(order.order_id || ''))}</h4>
                                <p>${escapeHtml(customerLine)}</p>
                            </div>
                            <span class="risk-badge ${escapeHtml(order.risk_level || 'low')}">${escapeHtml(String(order.risk_level || 'low').toUpperCase())} RISK</span>
                        </div>
                        <div class="risk-details">
                            <div class="detail-item">
                                <div class="detail-label">Order Value</div>
                                <div class="detail-value">Rs ${amount.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}</div>
                            </div>
                            <div class="detail-item">
                                <div class="detail-label">Payment Method</div>
                                <div class="detail-value">${escapeHtml(order.payment_method || 'N/A')}</div>
                            </div>
                            <div class="detail-item">
                                <div class="detail-label">Order Date</div>
                                <div class="detail-value">${formatDate(order.order_created_at || order.created_at)}</div>
                            </div>
                            <div class="detail-item">
                                <div class="detail-label">Risk Score</div>
                                <div class="detail-value">${escapeHtml(String(order.risk_score || 0))}/100</div>
                            </div>
                        </div>
                        <div class="risk-flags">
                            ${flags.map((flag) => `<span class="flag">${escapeHtml(flag)}</span>`).join('')}
                        </div>
                        <div class="risk-actions">
                            ${showReviewActions ? `<button class="action-btn btn-approve" onclick="updateRiskStatus(${Number(order.id)}, 'approved')">Approve Order</button>` : ''}
                            ${showReviewActions ? `<button class="action-btn btn-block" onclick="updateRiskStatus(${Number(order.id)}, 'blocked')">Block Customer</button>` : ''}
                            <button class="action-btn btn-review" onclick="viewOrderDetails(${Number(order.order_id)})">View Details</button>
                        </div>
                    </div>
                `;
            }).join('');
        }

        async function updateRiskStatus(riskId, status) {
            if (!confirm(`Are you sure you want to mark this risk as ${status}?`)) {
                return;
            }

            try {
                const formData = new FormData();
                formData.append('risk_id', riskId);
                formData.append('status', status);

                const response = await fetch('update_risk_status.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();
                if (!data.success) {
                    throw new Error(data.message || 'Unable to update status');
                }

                alert(data.message);
                loadRiskOrders();
            } catch (error) {
                alert(error.message || 'Unable to update status');
            }
        }

        function switchTab(tab, event) {
            currentTab = tab;
            document.querySelectorAll('.tab').forEach((button) => button.classList.remove('active'));
            if (event && event.target) {
                event.target.classList.add('active');
            }
            renderRiskOrders();
        }

        function viewOrderDetails(orderId) {
            window.open('order_view.php?id=' + orderId, '_blank');
        }

        function formatDate(dateString) {
            if (!dateString) {
                return 'N/A';
            }

            const date = new Date(dateString);
            if (Number.isNaN(date.getTime())) {
                return 'N/A';
            }

            return date.toLocaleDateString('en-IN', {
                year: 'numeric',
                month: 'short',
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            });
        }

        function escapeHtml(value) {
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }
    </script>
</body>
</html>
