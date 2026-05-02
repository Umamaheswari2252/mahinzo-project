<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analytics Dashboard - Mahinzo</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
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
            max-width: 1600px;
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
            max-width: 1600px;
            margin: 0 auto;
            padding: 30px;
        }

        .date-filter {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 30px;
            display: flex;
            gap: 15px;
            align-items: flex-end;
        }

        .filter-group {
            flex: 1;
        }

        .filter-group label {
            display: block;
            font-size: 13px;
            font-weight: 500;
            color: #555;
            margin-bottom: 5px;
        }

        .filter-group input,
        .filter-group select {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 14px;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .btn-primary:hover {
            opacity: 0.9;
            transform: translateY(-1px);
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            border-left: 4px solid #667eea;
            transition: all 0.3s;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.12);
        }

        .stat-card.revenue { border-left-color: #10b981; }
        .stat-card.orders { border-left-color: #667eea; }
        .stat-card.customers { border-left-color: #f59e0b; }
        .stat-card.avg-order { border-left-color: #8b5cf6; }
        .stat-card.pending { border-left-color: #ef4444; }
        .stat-card.conversion { border-left-color: #06b6d4; }

        .stat-card h3 {
            font-size: 14px;
            color: #666;
            margin-bottom: 10px;
            font-weight: 500;
        }

        .stat-value {
            font-size: 32px;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .stat-change {
            font-size: 13px;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .stat-change.positive {
            color: #10b981;
        }

        .stat-change.negative {
            color: #ef4444;
        }

        .charts-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(500px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .chart-card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }

        .chart-card.full-width {
            grid-column: 1 / -1;
        }

        .chart-title {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 20px;
            color: #111827;
        }

        .chart-container {
            position: relative;
            height: 300px;
        }

        .chart-container.tall {
            height: 400px;
        }

        .top-items {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 20px;
        }

        .top-items-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }

        .top-list {
            list-style: none;
        }

        .top-list li {
            padding: 12px 0;
            border-bottom: 1px solid #f3f4f6;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .top-list li:last-child {
            border-bottom: none;
        }

        .item-name {
            font-weight: 500;
            color: #374151;
        }

        .item-value {
            font-weight: 600;
            color: #667eea;
        }

        .loading {
            text-align: center;
            padding: 40px;
            color: #9ca3af;
        }

        .alert {
            padding: 12px 16px;
            border-radius: 6px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .alert-info {
            background: #dbeafe;
            color: #1e40af;
            border-left: 4px solid #3b82f6;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <div>
                <h1>📊 Analytics Dashboard</h1>
                <p>Comprehensive insights - Sales, revenue, trends & performance metrics</p>
            </div>
            <a href="report_management_dashboard.php" class="back-btn">Back to Dashboard</a>
        </div>
    </div>

    <div class="container">
        <!-- Date Filter -->
        <div class="date-filter">
            <div class="filter-group">
                <label>Date Range</label>
                <select id="date-range">
                    <option value="today">Today</option>
                    <option value="yesterday">Yesterday</option>
                    <option value="7days" selected>Last 7 Days</option>
                    <option value="30days">Last 30 Days</option>
                    <option value="90days">Last 90 Days</option>
                    <option value="custom">Custom Range</option>
                </select>
            </div>
            <div class="filter-group" id="custom-from-group" style="display: none;">
                <label>From Date</label>
                <input type="date" id="date-from">
            </div>
            <div class="filter-group" id="custom-to-group" style="display: none;">
                <label>To Date</label>
                <input type="date" id="date-to">
            </div>
            <button class="btn btn-primary" onclick="loadAnalytics()">📊 Load Analytics</button>
        </div>

        <!-- Key Metrics -->
        <div class="stats-grid">
            <div class="stat-card revenue">
                <h3>Total Revenue</h3>
                <div class="stat-value" id="total-revenue">₹0</div>
                <div class="stat-change positive" id="revenue-change">
                    <span>↑ 0%</span> vs previous period
                </div>
            </div>
            <div class="stat-card orders">
                <h3>Total Orders</h3>
                <div class="stat-value" id="total-orders">0</div>
                <div class="stat-change positive" id="orders-change">
                    <span>↑ 0%</span> vs previous period
                </div>
            </div>
            <div class="stat-card customers">
                <h3>Unique Customers</h3>
                <div class="stat-value" id="unique-customers">0</div>
                <div class="stat-change positive" id="customers-change">
                    <span>↑ 0%</span> vs previous period
                </div>
            </div>
            <div class="stat-card avg-order">
                <h3>Avg Order Value</h3>
                <div class="stat-value" id="avg-order">₹0</div>
                <div class="stat-change positive" id="avg-change">
                    <span>↑ 0%</span> vs previous period
                </div>
            </div>
            <div class="stat-card pending">
                <h3>Pending Orders</h3>
                <div class="stat-value" id="pending-orders">0</div>
                <div class="stat-change">
                    Requires attention
                </div>
            </div>
            <div class="stat-card conversion">
                <h3>Completion Rate</h3>
                <div class="stat-value" id="completion-rate">0%</div>
                <div class="stat-change">
                    Delivered orders
                </div>
            </div>
        </div>

        <!-- Charts Grid -->
        <div class="charts-grid">
            <!-- Revenue Trend -->
            <div class="chart-card full-width">
                <h3 class="chart-title">📈 Revenue Trend</h3>
                <div class="chart-container tall">
                    <canvas id="revenueChart"></canvas>
                </div>
            </div>

            <!-- Order Status Distribution -->
            <div class="chart-card">
                <h3 class="chart-title">📦 Order Status Distribution</h3>
                <div class="chart-container">
                    <canvas id="statusChart"></canvas>
                </div>
            </div>

            <!-- Payment Methods -->
            <div class="chart-card">
                <h3 class="chart-title">💳 Payment Methods</h3>
                <div class="chart-container">
                    <canvas id="paymentChart"></canvas>
                </div>
            </div>

            <!-- Hourly Orders Pattern -->
            <div class="chart-card full-width">
                <h3 class="chart-title">🕐 Orders by Hour</h3>
                <div class="chart-container">
                    <canvas id="hourlyChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Top Items -->
        <div class="top-items">
            <h3 class="chart-title">🏆 Top Performers</h3>
            <div class="top-items-grid">
                <div>
                    <h4 style="color: #667eea; margin-bottom: 15px;">Top 5 Products</h4>
                    <ul class="top-list" id="top-products">
                        <li><div class="loading">Loading...</div></li>
                    </ul>
                </div>
                <div>
                    <h4 style="color: #667eea; margin-bottom: 15px;">Top 5 Customers</h4>
                    <ul class="top-list" id="top-customers">
                        <li><div class="loading">Loading...</div></li>
                    </ul>
                </div>
                <div>
                    <h4 style="color: #667eea; margin-bottom: 15px;">Top 5 Cities</h4>
                    <ul class="top-list" id="top-cities">
                        <li><div class="loading">Loading...</div></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <script>
        let charts = {};

        document.addEventListener('DOMContentLoaded', function() {
            // Initialize date range selector
            document.getElementById('date-range').addEventListener('change', function() {
                const customGroups = document.querySelectorAll('#custom-from-group, #custom-to-group');
                if (this.value === 'custom') {
                    customGroups.forEach(el => el.style.display = 'block');
                } else {
                    customGroups.forEach(el => el.style.display = 'none');
                }
            });

            // Set default dates
            const today = new Date();
            document.getElementById('date-to').valueAsDate = today;
            const weekAgo = new Date(today);
            weekAgo.setDate(weekAgo.getDate() - 7);
            document.getElementById('date-from').valueAsDate = weekAgo;

            // Load initial analytics
            loadAnalytics();
        });

        async function loadAnalytics() {
            try {
                const dateRange = document.getElementById('date-range').value;
                let dateFrom = '';
                let dateTo = '';

                if (dateRange === 'custom') {
                    dateFrom = document.getElementById('date-from').value;
                    dateTo = document.getElementById('date-to').value;
                }

                const params = new URLSearchParams({
                    range: dateRange,
                    date_from: dateFrom,
                    date_to: dateTo
                });

                const response = await fetch('../order_management/fetch_analytics.php?' + params);
                const data = await response.json();

                if (!data.success) {
                    throw new Error(data.message || 'Failed to load analytics');
                }

                updateMetrics(data.metrics);
                updateCharts(data.charts);
                updateTopLists(data.top);

            } catch (error) {
                console.error('Error loading analytics:', error);
                alert('Error loading analytics: ' + error.message);
            }
        }

        function updateMetrics(metrics) {
            document.getElementById('total-revenue').textContent = '₹' + formatNumber(metrics.total_revenue);
            document.getElementById('total-orders').textContent = metrics.total_orders;
            document.getElementById('unique-customers').textContent = metrics.unique_customers;
            document.getElementById('avg-order').textContent = '₹' + formatNumber(metrics.avg_order_value);
            document.getElementById('pending-orders').textContent = metrics.pending_orders;
            document.getElementById('completion-rate').textContent = metrics.completion_rate + '%';

            // Update changes
            updateChange('revenue-change', metrics.revenue_change);
            updateChange('orders-change', metrics.orders_change);
            updateChange('customers-change', metrics.customers_change);
            updateChange('avg-change', metrics.avg_change);
        }

        function updateChange(elementId, value) {
            const element = document.getElementById(elementId);
            const isPositive = value >= 0;
            element.className = 'stat-change ' + (isPositive ? 'positive' : 'negative');
            element.innerHTML = `<span>${isPositive ? '↑' : '↓'} ${Math.abs(value)}%</span> vs previous period`;
        }

        function updateCharts(chartData) {
            // Revenue Trend Chart
            if (charts.revenue) charts.revenue.destroy();
            const revenueCtx = document.getElementById('revenueChart').getContext('2d');
            charts.revenue = new Chart(revenueCtx, {
                type: 'line',
                data: {
                    labels: chartData.revenue.labels,
                    datasets: [{
                        label: 'Revenue',
                        data: chartData.revenue.data,
                        borderColor: '#667eea',
                        backgroundColor: 'rgba(102, 126, 234, 0.1)',
                        fill: true,
                        tension: 0.4
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return '₹' + formatNumber(value);
                                }
                            }
                        }
                    }
                }
            });

            // Order Status Chart
            if (charts.status) charts.status.destroy();
            const statusCtx = document.getElementById('statusChart').getContext('2d');
            charts.status = new Chart(statusCtx, {
                type: 'doughnut',
                data: {
                    labels: chartData.status.labels,
                    datasets: [{
                        data: chartData.status.data,
                        backgroundColor: [
                            '#fbbf24', '#667eea', '#06b6d4', '#10b981',
                            '#ef4444', '#8b5cf6', '#f59e0b'
                        ]
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });

            // Payment Methods Chart
            if (charts.payment) charts.payment.destroy();
            const paymentCtx = document.getElementById('paymentChart').getContext('2d');
            charts.payment = new Chart(paymentCtx, {
                type: 'pie',
                data: {
                    labels: chartData.payment.labels,
                    datasets: [{
                        data: chartData.payment.data,
                        backgroundColor: ['#10b981', '#667eea', '#f59e0b', '#ef4444']
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom'
                        }
                    }
                }
            });

            // Hourly Orders Chart
            if (charts.hourly) charts.hourly.destroy();
            const hourlyCtx = document.getElementById('hourlyChart').getContext('2d');
            charts.hourly = new Chart(hourlyCtx, {
                type: 'bar',
                data: {
                    labels: chartData.hourly.labels,
                    datasets: [{
                        label: 'Orders',
                        data: chartData.hourly.data,
                        backgroundColor: '#667eea'
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                stepSize: 1
                            }
                        }
                    }
                }
            });
        }

        function updateTopLists(top) {
            // Top Products
            const productsList = document.getElementById('top-products');
            productsList.innerHTML = top.products.map(item => `
                <li>
                    <span class="item-name">${item.name}</span>
                    <span class="item-value">${item.count} orders</span>
                </li>
            `).join('');

            // Top Customers
            const customersList = document.getElementById('top-customers');
            customersList.innerHTML = top.customers.map(item => `
                <li>
                    <span class="item-name">${item.name}</span>
                    <span class="item-value">₹${formatNumber(item.total)}</span>
                </li>
            `).join('');

            // Top Cities
            const citiesList = document.getElementById('top-cities');
            citiesList.innerHTML = top.cities.map(item => `
                <li>
                    <span class="item-name">${item.name}</span>
                    <span class="item-value">${item.count} orders</span>
                </li>
            `).join('');
        }

        function formatNumber(num) {
            return parseFloat(num).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ",");
        }
    </script>
</body>
</html>
