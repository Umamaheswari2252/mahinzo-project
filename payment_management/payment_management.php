<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Management - Order Management</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Times New Roman', Times, serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }

        .container {
            max-width: 1600px;
            margin: 0 auto;
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            overflow: hidden;
        }

        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 25px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        .header h1 {
            font-size: 28px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .header-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
        }

        .btn-primary {
            background: white;
            color: #667eea;
        }

        .btn-success {
            background: #28a745;
            color: white;
        }

        .btn-danger {
            background: #dc3545;
            color: white;
        }

        .btn-info {
            background: #17a2b8;
            color: white;
        }

        .btn-warning {
            background: #ffc107;
            color: #000;
        }

        .btn-secondary {
            background: #6c757d;
            color: white;
        }

        .btn-sm {
            padding: 5px 12px;
            font-size: 13px;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }

        .content {
            padding: 30px;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: linear-gradient(135deg, #f8f9fa, #e9ecef);
            padding: 25px;
            border-radius: 12px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            cursor: pointer;
            transition: transform 0.3s;
            border-left: 5px solid #667eea;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .stat-card.revenue {
            border-left-color: #28a745;
            background: linear-gradient(135deg, #d4edda, #c3e6cb);
        }

        .stat-card.pending {
            border-left-color: #ffc107;
            background: linear-gradient(135deg, #fff3cd, #ffeaa7);
        }

        .stat-card.cod {
            border-left-color: #fd7e14;
            background: linear-gradient(135deg, #ffe5d0, #ffd5b8);
        }

        .stat-card.online {
            border-left-color: #0dcaf0;
            background: linear-gradient(135deg, #cff4fc, #b8ebf7);
        }

        .stat-card.failed {
            border-left-color: #dc3545;
            background: linear-gradient(135deg, #f8d7da, #f1aeb5);
        }

        .stat-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .stat-icon {
            font-size: 40px;
        }

        .stat-label {
            font-size: 13px;
            color: #6c757d;
            font-weight: 600;
            margin-bottom: 5px;
        }

        .stat-value {
            font-size: 28px;
            font-weight: bold;
            color: #333;
        }

        .stat-subtext {
            font-size: 12px;
            color: #6c757d;
            margin-top: 5px;
        }

        /* Filters */
        .filters {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 20px;
        }

        .filters-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 15px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .form-group label {
            font-size: 13px;
            font-weight: 600;
            color: #495057;
            margin-bottom: 5px;
        }

        .form-control {
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 6px;
            font-size: 14px;
            transition: border-color 0.3s;
        }

        .form-control:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .filter-actions {
            display: flex;
            gap: 10px;
            align-items: flex-end;
        }

        /* Tab Navigation */
        .tab-nav {
            display: flex;
            gap: 5px;
            margin-bottom: 20px;
            border-bottom: 2px solid #dee2e6;
        }

        .tab-btn {
            padding: 12px 25px;
            border: none;
            background: none;
            cursor: pointer;
            font-weight: 600;
            color: #6c757d;
            border-bottom: 3px solid transparent;
            transition: all 0.3s;
        }

        .tab-btn:hover {
            color: #667eea;
        }

        .tab-btn.active {
            color: #667eea;
            border-bottom-color: #667eea;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        /* Table */
        .table-container {
            overflow-x: auto;
            border-radius: 12px;
            border: 1px solid #dee2e6;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background: white;
        }

        thead {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        thead th {
            padding: 15px 12px;
            text-align: left;
            font-weight: 600;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            white-space: nowrap;
        }

        tbody tr {
            border-bottom: 1px solid #dee2e6;
            transition: background-color 0.2s;
        }

        tbody tr:hover {
            background-color: #f8f9fa;
        }

        tbody td {
            padding: 12px;
            font-size: 14px;
        }

        /* Badges */
        .badge {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }

        .badge-paid {
            background: #d1e7dd;
            color: #0a3622;
        }

        .badge-pending {
            background: #fff3cd;
            color: #664d03;
        }

        .badge-failed {
            background: #f8d7da;
            color: #842029;
        }

        .badge-refunded {
            background: #d3d3d4;
            color: #41464b;
        }

        .badge-cod {
            background: #ffe5d0;
            color: #984c0c;
        }

        .badge-online {
            background: #cff4fc;
            color: #055160;
        }

        .badge-success {
            background: #d1e7dd;
            color: #0f5132;
        }

        .badge-collected {
            background: #d1e7dd;
            color: #0a3622;
        }

        .badge-not-collected {
            background: #f8d7da;
            color: #842029;
        }

        /* Modal */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
            align-items: center;
            justify-content: center;
        }

        .modal.active {
            display: flex;
        }

        .modal-content {
            background: white;
            padding: 30px;
            border-radius: 15px;
            max-width: 600px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 10px 40px rgba(0,0,0,0.3);
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #f8f9fa;
        }

        .modal-header h3 {
            font-size: 20px;
            color: #333;
        }

        .close-btn {
            font-size: 28px;
            color: #999;
            cursor: pointer;
            background: none;
            border: none;
        }

        .close-btn:hover {
            color: #333;
        }

        /* Info Row */
        .info-row {
            display: flex;
            justify-content: space-between;
            padding: 12px 0;
            border-bottom: 1px solid #f8f9fa;
        }

        .info-row:last-child {
            border-bottom: none;
        }

        .info-label {
            font-weight: 600;
            color: #6c757d;
            font-size: 14px;
        }

        .info-value {
            color: #333;
            font-weight: 500;
            font-size: 14px;
            text-align: right;
        }

        /* Alert */
        .alert {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .alert-success {
            background: #d1e7dd;
            color: #0f5132;
            border: 1px solid #badbcc;
        }

        .alert-danger {
            background: #f8d7da;
            color: #842029;
            border: 1px solid #f5c2c7;
        }

        .alert-warning {
            background: #fff3cd;
            color: #664d03;
            border: 1px solid #ffecb5;
        }

        .alert .close-alert {
            margin-left: auto;
            cursor: pointer;
            font-size: 20px;
            opacity: 0.6;
        }

        .alert .close-alert:hover {
            opacity: 1;
        }

        /* Loading */
        .loading {
            text-align: center;
            padding: 40px;
            color: #6c757d;
        }

        .spinner {
            border: 4px solid #f3f3f3;
            border-top: 4px solid #667eea;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            animation: spin 1s linear infinite;
            margin: 0 auto 15px;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #6c757d;
        }

        .empty-state-icon {
            font-size: 64px;
            margin-bottom: 20px;
            opacity: 0.5;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .header {
                flex-direction: column;
                align-items: flex-start;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .filters-row {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <h1>💳 Payment Management</h1>
            <div class="header-actions">
                <a href="dashboard.php" class="btn btn-primary">← Back to Dashboard</a>
                <a href="order_master_list.php" class="btn btn-info">📋 View Orders</a>
                <button class="btn btn-success" onclick="exportPayments()">📥 Export</button>
                <button class="btn btn-secondary" onclick="refreshData()">🔄 Refresh</button>
            </div>
        </div>

        <div class="content">
            <!-- Alert Container -->
            <div id="alert-container"></div>

            <!-- Stats Grid -->
            <div class="stats-grid">
                <div class="stat-card revenue" onclick="filterByStatus('all')">
                    <div class="stat-header">
                        <div>
                            <div class="stat-label">Total Revenue</div>
                            <div class="stat-value" id="stat-revenue">₹0.00</div>
                            <div class="stat-subtext">All time earnings</div>
                        </div>
                        <div class="stat-icon">💰</div>
                    </div>
                </div>

                <div class="stat-card pending" onclick="filterByStatus('pending')">
                    <div class="stat-header">
                        <div>
                            <div class="stat-label">Pending Payments</div>
                            <div class="stat-value" id="stat-pending-amount">₹0.00</div>
                            <div class="stat-subtext"><span id="stat-pending-count">0</span> orders</div>
                        </div>
                        <div class="stat-icon">⏳</div>
                    </div>
                </div>

                <div class="stat-card cod" onclick="filterByMethod('COD')">
                    <div class="stat-header">
                        <div>
                            <div class="stat-label">COD Payments</div>
                            <div class="stat-value" id="stat-cod-amount">₹0.00</div>
                            <div class="stat-subtext"><span id="stat-cod-count">0</span> orders</div>
                        </div>
                        <div class="stat-icon">💵</div>
                    </div>
                </div>

                <div class="stat-card online" onclick="filterByMethod('ONLINE')">
                    <div class="stat-header">
                        <div>
                            <div class="stat-label">Online Payments</div>
                            <div class="stat-value" id="stat-online-amount">₹0.00</div>
                            <div class="stat-subtext"><span id="stat-online-count">0</span> orders</div>
                        </div>
                        <div class="stat-icon">💳</div>
                    </div>
                </div>

                <div class="stat-card" onclick="filterCODNotCollected()">
                    <div class="stat-header">
                        <div>
                            <div class="stat-label">COD Not Collected</div>
                            <div class="stat-value" id="stat-cod-uncollected">₹0.00</div>
                            <div class="stat-subtext"><span id="stat-cod-uncollected-count">0</span> orders</div>
                        </div>
                        <div class="stat-icon">⚠️</div>
                    </div>
                </div>

                <div class="stat-card failed" onclick="filterByStatus('failed')">
                    <div class="stat-header">
                        <div>
                            <div class="stat-label">Failed Payments</div>
                            <div class="stat-value" id="stat-failed-amount">₹0.00</div>
                            <div class="stat-subtext"><span id="stat-failed-count">0</span> orders</div>
                        </div>
                        <div class="stat-icon">❌</div>
                    </div>
                </div>
            </div>

            <!-- Filters -->
            <div class="filters">
                <div class="filters-row">
                    <div class="form-group">
                        <label>Search</label>
                        <input type="text" class="form-control" id="search-input" placeholder="Order ID, Customer Name, Transaction ID...">
                    </div>
                    <div class="form-group">
                        <label>Payment Status</label>
                        <select class="form-control" id="filter-payment-status">
                            <option value="">All Status</option>
                            <option value="pending">Pending</option>
                            <option value="paid">Paid</option>
                            <option value="failed">Failed</option>
                            <option value="refunded">Refunded</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Payment Method</label>
                        <select class="form-control" id="filter-payment-method">
                            <option value="">All Methods</option>
                            <option value="COD">Cash on Delivery</option>
                            <option value="ONLINE">Online Payment</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Date Range</label>
                        <select class="form-control" id="filter-date-range">
                            <option value="all">All Time</option>
                            <option value="today">Today</option>
                            <option value="yesterday">Yesterday</option>
                            <option value="week">This Week</option>
                            <option value="month">This Month</option>
                            <option value="custom">Custom Range</option>
                        </select>
                    </div>
                </div>
                <div class="filter-actions">
                    <button class="btn btn-primary" onclick="applyFilters()">🔍 Apply Filters</button>
                    <button class="btn btn-secondary" onclick="resetFilters()">🔄 Reset</button>
                </div>
            </div>

            <!-- Tab Navigation -->
            <div class="tab-nav">
                <button class="tab-btn active" onclick="switchTab('all')">All Payments</button>
                <button class="tab-btn" onclick="switchTab('cod')">COD Payments</button>
                <button class="tab-btn" onclick="switchTab('online')">Online Payments</button>
                <button class="tab-btn" onclick="switchTab('pending')">Pending</button>
            </div>

            <!-- Payments Table -->
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Customer</th>
                            <th>Amount</th>
                            <th>Payment Method</th>
                            <th>Payment Status</th>
                            <th>COD Status</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="payments-tbody">
                        <tr>
                            <td colspan="8">
                                <div class="loading">
                                    <div class="spinner"></div>
                                    <p>Loading payments...</p>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Payment Details Modal -->
    <div class="modal" id="payment-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>💳 Payment Details</h3>
                <button class="close-btn" onclick="closeModal('payment-modal')">&times;</button>
            </div>
            <div id="payment-details-content">
                <!-- Content will be populated dynamically -->
            </div>
        </div>
    </div>

    <!-- Mark COD Collected Modal -->
    <div class="modal" id="cod-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>💵 Mark COD as Collected</h3>
                <button class="close-btn" onclick="closeModal('cod-modal')">&times;</button>
            </div>
            <div>
                <div class="form-group" style="margin-bottom: 15px;">
                    <label>Order Number</label>
                    <input type="text" class="form-control" id="cod-order-number" readonly>
                </div>
                <div class="form-group" style="margin-bottom: 15px;">
                    <label>Amount to Collect</label>
                    <input type="text" class="form-control" id="cod-amount" readonly>
                </div>
                <div class="form-group" style="margin-bottom: 15px;">
                    <label>Collection Date</label>
                    <input type="date" class="form-control" id="cod-collection-date">
                </div>
                <div class="form-group" style="margin-bottom: 20px;">
                    <label>Notes (Optional)</label>
                    <textarea class="form-control" id="cod-notes" placeholder="Add any notes..."></textarea>
                </div>
                <button class="btn btn-success" onclick="markCODCollected()">✓ Mark as Collected</button>
                <button class="btn btn-secondary" onclick="closeModal('cod-modal')">Cancel</button>
            </div>
        </div>
    </div>

    <script>
        let allPayments = [];
        let currentFilter = 'all';
        let currentTab = 'all';
        let currentOrderId = null;

        // Load payments on page load
        document.addEventListener('DOMContentLoaded', function() {
            loadPayments();
            
            // Set today's date for COD collection
            document.getElementById('cod-collection-date').valueAsDate = new Date();
        });

        // Load payments from database
        function loadPayments() {
            fetch('fetch_payments.php')
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        allPayments = data.payments;
                        updateStats(data.stats);
                        renderPayments();
                    } else {
                        showError('Failed to load payments');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    showError('Error loading payments');
                });
        }

        // Update statistics
        function updateStats(stats) {
            document.getElementById('stat-revenue').textContent = '₹' + formatAmount(stats.total_revenue || 0);
            document.getElementById('stat-pending-amount').textContent = '₹' + formatAmount(stats.pending_amount || 0);
            document.getElementById('stat-pending-count').textContent = stats.pending_count || 0;
            document.getElementById('stat-cod-amount').textContent = '₹' + formatAmount(stats.cod_amount || 0);
            document.getElementById('stat-cod-count').textContent = stats.cod_count || 0;
            document.getElementById('stat-online-amount').textContent = '₹' + formatAmount(stats.online_amount || 0);
            document.getElementById('stat-online-count').textContent = stats.online_count || 0;
            document.getElementById('stat-cod-uncollected').textContent = '₹' + formatAmount(stats.cod_uncollected || 0);
            document.getElementById('stat-cod-uncollected-count').textContent = stats.cod_uncollected_count || 0;
            document.getElementById('stat-failed-amount').textContent = '₹' + formatAmount(stats.failed_amount || 0);
            document.getElementById('stat-failed-count').textContent = stats.failed_count || 0;
        }

        // Render payments table
        function renderPayments() {
            const tbody = document.getElementById('payments-tbody');
            
            let filteredPayments = allPayments.filter(payment => {
                // Tab filter
                if (currentTab === 'cod' && payment.payment_method !== 'COD') return false;
                if (currentTab === 'online' && payment.payment_method !== 'ONLINE') return false;
                if (currentTab === 'pending' && payment.payment_status !== 'pending') return false;
                
                // Other filters
                const searchTerm = document.getElementById('search-input').value.toLowerCase();
                if (searchTerm && !matchesSearch(payment, searchTerm)) return false;
                
                const statusFilter = document.getElementById('filter-payment-status').value;
                if (statusFilter && payment.payment_status !== statusFilter) return false;
                
                const methodFilter = document.getElementById('filter-payment-method').value;
                if (methodFilter && payment.payment_method !== methodFilter) return false;
                
                return true;
            });

            if (filteredPayments.length === 0) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="8">
                            <div class="empty-state">
                                <div class="empty-state-icon">💳</div>
                                <h3>No Payments Found</h3>
                                <p>No payments match your current filters.</p>
                            </div>
                        </td>
                    </tr>
                `;
                return;
            }

            let html = '';
            filteredPayments.forEach(payment => {
                const codCollected = payment.is_cod && payment.cod_collected;
                const codStatus = payment.payment_method === 'COD' 
                    ? (codCollected ? 'collected' : 'not-collected')
                    : '-';

                html += `
                    <tr>
                        <td><strong>${payment.order_number || '#' + payment.id}</strong></td>
                        <td>
                            <div>${payment.customer_name || 'N/A'}</div>
                            <div style="font-size: 12px; color: #6c757d;">${payment.customer_phone || ''}</div>
                        </td>
                        <td><strong>₹${parseFloat(payment.total_amount || 0).toFixed(2)}</strong></td>
                        <td><span class="badge badge-${payment.payment_method.toLowerCase()}">${payment.payment_method}</span></td>
                        <td><span class="badge badge-${payment.payment_status}">${payment.payment_status}</span></td>
                        <td>${payment.payment_method === 'COD' 
                            ? `<span class="badge badge-${codStatus}">${codCollected ? 'Collected' : 'Not Collected'}</span>`
                            : '-'
                        }</td>
                        <td>${formatDate(payment.created_at)}</td>
                        <td>
                            <button class="btn btn-info btn-sm" onclick="viewPaymentDetails(${payment.id})" title="View Details">👁️</button>
                            ${payment.payment_method === 'COD' && !codCollected 
                                ? `<button class="btn btn-success btn-sm" onclick="openCODModal(${payment.id})" title="Mark Collected">💵</button>`
                                : ''}
                            <a href="../order_management/order_view.php?id=${payment.id}" class="btn btn-secondary btn-sm" title="View Order">📦</a>
                        </td>
                    </tr>
                `;
            });

            tbody.innerHTML = html;
        }

        // Format amount
        function formatAmount(amount) {
            return parseFloat(amount || 0).toFixed(2);
        }

        // Format date
        function formatDate(dateString) {
            if (!dateString) return 'N/A';
            const date = new Date(dateString);
            return date.toLocaleDateString() + '<br><small>' + date.toLocaleTimeString('en-US', {hour: '2-digit', minute:'2-digit'}) + '</small>';
        }

        // Check if payment matches search
        function matchesSearch(payment, term) {
            return (
                (payment.order_number && payment.order_number.toLowerCase().includes(term)) ||
                (payment.customer_name && payment.customer_name.toLowerCase().includes(term)) ||
                (payment.customer_phone && payment.customer_phone.toLowerCase().includes(term)) ||
                (payment.razorpay_payment_id && payment.razorpay_payment_id.toLowerCase().includes(term)) ||
                (payment.id && payment.id.toString().includes(term))
            );
        }

        // Switch tabs
        function switchTab(tab) {
            currentTab = tab;
            
            // Update active tab button
            document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
            event.target.classList.add('active');
            
            renderPayments();
        }

        // Filter functions
        function filterByStatus(status) {
            if (status === 'all') {
                document.getElementById('filter-payment-status').value = '';
            } else {
                document.getElementById('filter-payment-status').value = status;
            }
            applyFilters();
        }

        function filterByMethod(method) {
            document.getElementById('filter-payment-method').value = method;
            applyFilters();
        }

        function filterCODNotCollected() {
            document.getElementById('filter-payment-method').value = 'COD';
            currentTab = 'cod';
            applyFilters();
        }

        function applyFilters() {
            renderPayments();
        }

        function resetFilters() {
            document.getElementById('search-input').value = '';
            document.getElementById('filter-payment-status').value = '';
            document.getElementById('filter-payment-method').value = '';
            document.getElementById('filter-date-range').value = 'all';
            currentTab = 'all';
            
            document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
            document.querySelector('.tab-btn').classList.add('active');
            
            renderPayments();
        }

        // View payment details
        function viewPaymentDetails(orderId) {
            const payment = allPayments.find(p => p.id === orderId);
            if (!payment) return;

            let html = `
                <div class="info-row">
                    <span class="info-label">Order Number:</span>
                    <span class="info-value">${payment.order_number || '#' + payment.id}</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Customer Name:</span>
                    <span class="info-value">${payment.customer_name || 'N/A'}</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Amount:</span>
                    <span class="info-value"><strong>₹${formatAmount(payment.total_amount)}</strong></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Payment Method:</span>
                    <span class="info-value"><span class="badge badge-${payment.payment_method.toLowerCase()}">${payment.payment_method}</span></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Payment Status:</span>
                    <span class="info-value"><span class="badge badge-${payment.payment_status}">${payment.payment_status}</span></span>
                </div>
            `;

            if (payment.payment_method === 'ONLINE') {
                html += `
                    <div class="info-row">
                        <span class="info-label">Transaction ID:</span>
                        <span class="info-value">${payment.razorpay_payment_id || 'N/A'}</span>
                    </div>
                    <div class="info-row">
                        <span class="info-label">Order ID:</span>
                        <span class="info-value">${payment.razorpay_order_id || 'N/A'}</span>
                    </div>
                `;
            }

            if (payment.payment_method === 'COD') {
                html += `
                    <div class="info-row">
                        <span class="info-label">COD Status:</span>
                        <span class="info-value"><span class="badge badge-${payment.cod_collected ? 'collected' : 'not-collected'}">${payment.cod_collected ? 'Collected' : 'Not Collected'}</span></span>
                    </div>
                `;
            }

            html += `
                <div class="info-row">
                    <span class="info-label">Order Date:</span>
                    <span class="info-value">${new Date(payment.created_at).toLocaleString()}</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Order Status:</span>
                    <span class="info-value"><span class="badge badge-${payment.order_status}">${payment.order_status}</span></span>
                </div>
            `;

            document.getElementById('payment-details-content').innerHTML = html;
            document.getElementById('payment-modal').classList.add('active');
        }

        // Open COD collection modal
        function openCODModal(orderId) {
            const payment = allPayments.find(p => p.id === orderId);
            if (!payment) return;

            currentOrderId = orderId;
            document.getElementById('cod-order-number').value = payment.order_number || '#' + payment.id;
            document.getElementById('cod-amount').value = '₹' + formatAmount(payment.total_amount);
            document.getElementById('cod-notes').value = '';
            document.getElementById('cod-collection-date').valueAsDate = new Date();
            
            document.getElementById('cod-modal').classList.add('active');
        }

        // Mark COD as collected
        function markCODCollected() {
            const collectionDate = document.getElementById('cod-collection-date').value;
            const notes = document.getElementById('cod-notes').value;

            const formData = new FormData();
            formData.append('order_id', currentOrderId);
            formData.append('collection_date', collectionDate);
            formData.append('notes', notes);

            fetch('mark_cod_collected.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showSuccess('COD marked as collected successfully!');
                    closeModal('cod-modal');
                    loadPayments();
                } else {
                    showError('Failed to mark COD as collected: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showError('Error marking COD as collected');
            });
        }

        // Export payments
        function exportPayments() {
            window.location.href = 'export_payments.php';
        }

        // Modal functions
        function closeModal(modalId) {
            document.getElementById(modalId).classList.remove('active');
        }

        // Alert functions
        function showSuccess(message) {
            showAlert(message, 'success');
        }

        function showError(message) {
            showAlert(message, 'danger');
        }

        function showWarning(message) {
            showAlert(message, 'warning');
        }

        function showAlert(message, type) {
            const alertContainer = document.getElementById('alert-container');
            const alertId = 'alert-' + Date.now();
            
            const alertHTML = `
                <div class="alert alert-${type}" id="${alertId}">
                    <span>${message}</span>
                    <span class="close-alert" onclick="document.getElementById('${alertId}').remove()">×</span>
                </div>
            `;
            
            alertContainer.innerHTML = alertHTML;
            
            setTimeout(() => {
                const alert = document.getElementById(alertId);
                if (alert) alert.remove();
            }, 5000);
        }

        // Refresh data
        function refreshData() {
            loadPayments();
            showSuccess('Data refreshed successfully!');
        }
    </script>
</body>
</html>
