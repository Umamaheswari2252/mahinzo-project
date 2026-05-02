<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SLA Monitoring - Mahinzo</title>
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

        .stat-card.critical { border-left-color: #ef4444; }
        .stat-card.warning { border-left-color: #f59e0b; }
        .stat-card.normal { border-left-color: #10b981; }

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

        .alert-card {
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 15px;
            transition: all 0.3s;
        }

        .alert-card:hover {
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }

        .alert-card.critical {
            border-left: 4px solid #ef4444;
            background: #fef2f2;
        }

        .alert-card.warning {
            border-left: 4px solid #f59e0b;
            background: #fffbeb;
        }

        .alert-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 15px;
        }

        .alert-info h4 {
            font-size: 16px;
            color: #111827;
            margin-bottom: 5px;
        }

        .alert-info p {
            font-size: 13px;
            color: #6b7280;
        }

        .timer-badge {
            padding: 6px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }

        .timer-badge.critical { background: #fee2e2; color: #991b1b; }
        .timer-badge.warning { background: #fef3c7; color: #92400e; }

        .alert-details {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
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

        .btn {
            padding: 8px 16px;
            border: none;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            font-family: 'Times New Roman', Times, serif;
        }

        .btn-primary {
            background: #667eea;
            color: white;
        }

        .btn:hover {
            opacity: 0.9;
        }

        .loading {
            text-align: center;
            padding: 40px;
            color: #9ca3af;
        }

        @media (max-width: 768px) {
            .header-content {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }

            .container {
                padding: 20px;
            }

            .alert-header {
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
                <h1>SLA Monitoring & Performance Tracking</h1>
                <p>Monitor late orders, shipment delays, delivery bottlenecks, and staff performance.</p>
            </div>
            <a href="dashboard.php" class="back-btn">Back to Dashboard</a>
        </div>
    </div>

    <div class="container">
        <div class="stats-grid">
            <div class="stat-card critical">
                <h3 id="late-orders">0</h3>
                <p>Late Orders (&gt;24h)</p>
            </div>
            <div class="stat-card warning">
                <h3 id="overdue-shipments">0</h3>
                <p>Overdue Shipments</p>
            </div>
            <div class="stat-card normal">
                <h3 id="avg-tat">0h</h3>
                <p>Avg Turn Around Time</p>
            </div>
            <div class="stat-card">
                <h3 id="on-time-rate">0%</h3>
                <p>On-Time Delivery Rate</p>
            </div>
        </div>

        <div class="tabs">
            <button class="tab active" onclick="switchTab('late', event)">Late Orders</button>
            <button class="tab" onclick="switchTab('overdue', event)">Overdue Shipments</button>
            <button class="tab" onclick="switchTab('delays', event)">Delivery Delays</button>
            <button class="tab" onclick="switchTab('performance', event)">Staff Performance</button>
        </div>

        <div id="alerts-container">
            <div class="loading">Loading SLA monitoring data...</div>
        </div>
    </div>

    <script>
        let allAlerts = [];
        let currentTab = 'late';

        document.addEventListener('DOMContentLoaded', function () {
            loadSLAData();
            setInterval(loadSLAData, 120000);
        });

        async function loadSLAData() {
            try {
                const response = await fetch('fetch_sla_data.php');
                const data = await response.json();

                if (!data.success) {
                    throw new Error(data.message || 'Failed to load SLA monitoring data');
                }

                allAlerts = data.alerts || [];
                updateStats(data.stats || {});
                renderAlerts();
            } catch (error) {
                console.error('Error loading SLA data:', error);
                document.getElementById('alerts-container').innerHTML = `
                    <div class="content-box" style="text-align: center; color: #ef4444; padding: 60px;">
                        <h3>Unable to load SLA data</h3>
                        <p>${error.message}</p>
                    </div>
                `;
            }
        }

        function updateStats(stats) {
            document.getElementById('late-orders').textContent = stats.late_orders || 0;
            document.getElementById('overdue-shipments').textContent = stats.overdue_shipments || 0;
            document.getElementById('avg-tat').textContent = (stats.avg_tat || 0) + 'h';
            document.getElementById('on-time-rate').textContent = (stats.on_time_rate || 0) + '%';
        }

        function renderAlerts() {
            const container = document.getElementById('alerts-container');
            const filtered = allAlerts.filter((alert) => {
                if (currentTab === 'late') return alert.type === 'late_order';
                if (currentTab === 'overdue') return alert.type === 'overdue_shipment';
                if (currentTab === 'delays') return alert.type === 'delivery_delay';
                if (currentTab === 'performance') return alert.type === 'staff_performance';
                return true;
            });

            if (filtered.length === 0) {
                container.innerHTML = `
                    <div class="content-box" style="text-align: center; color: #9ca3af; padding: 60px;">
                        <h3>No alerts in this category</h3>
                        <p>Everything is running smoothly</p>
                    </div>
                `;
                return;
            }

            container.innerHTML = filtered.map((alert) => {
                const detailsHtml = (alert.details || []).map((detail) => `
                    <div class="detail-item">
                        <div class="detail-label">${detail.label}</div>
                        <div class="detail-value" style="${detail.highlight ? 'color: #ef4444;' : ''}">${detail.value}</div>
                    </div>
                `).join('');

                const viewButton = alert.order_id ? `
                    <button class="btn btn-primary" onclick="viewOrderDetails(${alert.order_id})">View Order</button>
                ` : '';

                return `
                    <div class="alert-card ${alert.severity}">
                        <div class="alert-header">
                            <div class="alert-info">
                                <h4>${alert.title}</h4>
                                <p>${alert.subtitle || ''}</p>
                            </div>
                            <span class="timer-badge ${alert.severity}">${alert.time_elapsed || 'Review'}</span>
                        </div>
                        <div class="alert-details">
                            ${detailsHtml}
                        </div>
                        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                            ${viewButton}
                            <button class="btn btn-primary" onclick="escalateOrder('${alert.id}')">Escalate</button>
                        </div>
                    </div>
                `;
            }).join('');
        }

        function switchTab(tab, event) {
            currentTab = tab;
            document.querySelectorAll('.tab').forEach((button) => button.classList.remove('active'));
            if (event && event.target) {
                event.target.classList.add('active');
            }
            renderAlerts();
        }

        function viewOrderDetails(orderId) {
            window.open('order_view.php?id=' + orderId, '_blank');
        }

        function escalateOrder(alertId) {
            alert('Escalation placeholder for: ' + alertId);
        }
    </script>
</body>
</html>
