<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Refund Management - Order Management</title>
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

        .stat-card.pending {
            border-left-color: #ffc107;
            background: linear-gradient(135deg, #fff3cd, #ffeaa7);
        }

        .stat-card.approved {
            border-left-color: #28a745;
            background: linear-gradient(135deg, #d4edda, #c3e6cb);
        }

        .stat-card.processing {
            border-left-color: #17a2b8;
            background: linear-gradient(135deg, #d1ecf1, #bee5eb);
        }

        .stat-card.completed {
            border-left-color: #0dcaf0;
            background: linear-gradient(135deg, #cff4fc, #b8ebf7);
        }

        .stat-card.rejected {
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

        .badge-pending {
            background: #fff3cd;
            color: #664d03;
        }

        .badge-approved {
            background: #d1e7dd;
            color: #0f5132;
        }

        .badge-processing {
            background: #d1ecf1;
            color: #055160;
        }

        .badge-completed {
            background: #cff4fc;
            color: #087990;
        }

        .badge-rejected {
            background: #f8d7da;
            color: #842029;
        }

        .badge-full {
            background: #e2e3e5;
            color: #383d41;
        }

        .badge-partial {
            background: #d3d3d4;
            color: #41464b;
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
            max-width: 700px;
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

        /* Form sections */
        .form-section {
            margin-bottom: 20px;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
        }

        .form-section-title {
            font-size: 16px;
            font-weight: 600;
            color: #333;
            margin-bottom: 15px;
        }

        .radio-group {
            display: flex;
            gap: 20px;
            margin-top: 10px;
        }

        .radio-option {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .radio-option input[type="radio"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }

        .radio-option label {
            cursor: pointer;
            margin: 0;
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
            <h1>↩️ Refund Management</h1>
            <div class="header-actions">
                <a href="dashboard.php" class="btn btn-primary">← Back to Dashboard</a>
                <a href="order_master_list.php" class="btn btn-info">📋 View Orders</a>
                <button class="btn btn-success" onclick="exportRefunds()">📥 Export</button>
                <button class="btn btn-secondary" onclick="refreshData()">🔄 Refresh</button>
            </div>
        </div>

        <div class="content">
            <!-- Alert Container -->
            <div id="alert-container"></div>

            <!-- Stats Grid -->
            <div class="stats-grid">
                <div class="stat-card pending" onclick="filterByStatus('pending')">
                    <div class="stat-header">
                        <div>
                            <div class="stat-label">Pending Refunds</div>
                            <div class="stat-value" id="stat-pending-amount">₹0.00</div>
                            <div class="stat-subtext"><span id="stat-pending-count">0</span> requests</div>
                        </div>
                        <div class="stat-icon">⏳</div>
                    </div>
                </div>

                <div class="stat-card approved" onclick="filterByStatus('approved')">
                    <div class="stat-header">
                        <div>
                            <div class="stat-label">Approved Refunds</div>
                            <div class="stat-value" id="stat-approved-amount">₹0.00</div>
                            <div class="stat-subtext"><span id="stat-approved-count">0</span> requests</div>
                        </div>
                        <div class="stat-icon">✅</div>
                    </div>
                </div>

                <div class="stat-card processing" onclick="filterByStatus('processing')">
                    <div class="stat-header">
                        <div>
                            <div class="stat-label">Processing Refunds</div>
                            <div class="stat-value" id="stat-processing-amount">₹0.00</div>
                            <div class="stat-subtext"><span id="stat-processing-count">0</span> requests</div>
                        </div>
                        <div class="stat-icon">⚙️</div>
                    </div>
                </div>

                <div class="stat-card completed" onclick="filterByStatus('completed')">
                    <div class="stat-header">
                        <div>
                            <div class="stat-label">Completed Refunds</div>
                            <div class="stat-value" id="stat-completed-amount">₹0.00</div>
                            <div class="stat-subtext"><span id="stat-completed-count">0</span> requests</div>
                        </div>
                        <div class="stat-icon">💰</div>
                    </div>
                </div>

                <div class="stat-card rejected" onclick="filterByStatus('rejected')">
                    <div class="stat-header">
                        <div>
                            <div class="stat-label">Rejected Refunds</div>
                            <div class="stat-value" id="stat-rejected-amount">₹0.00</div>
                            <div class="stat-subtext"><span id="stat-rejected-count">0</span> requests</div>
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
                        <input type="text" class="form-control" id="search-input" placeholder="Order ID, Customer Name, Refund ID...">
                    </div>
                    <div class="form-group">
                        <label>Refund Status</label>
                        <select class="form-control" id="filter-status">
                            <option value="">All Status</option>
                            <option value="pending">Pending</option>
                            <option value="approved">Approved</option>
                            <option value="processing">Processing</option>
                            <option value="completed">Completed</option>
                            <option value="rejected">Rejected</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Refund Type</label>
                        <select class="form-control" id="filter-type">
                            <option value="">All Types</option>
                            <option value="full">Full Refund</option>
                            <option value="partial">Partial Refund</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Date Range</label>
                        <select class="form-control" id="filter-date-range">
                            <option value="all">All Time</option>
                            <option value="today">Today</option>
                            <option value="week">This Week</option>
                            <option value="month">This Month</option>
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
                <button class="tab-btn active" onclick="switchTab('all')">All Refunds</button>
                <button class="tab-btn" onclick="switchTab('pending')">Pending Approval</button>
                <button class="tab-btn" onclick="switchTab('approved')">Approved</button>
                <button class="tab-btn" onclick="switchTab('processing')">Processing</button>
            </div>

            <!-- Refunds Table -->
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Refund ID</th>
                            <th>Order #</th>
                            <th>Customer</th>
                            <th>Amount</th>
                            <th>Type</th>
                            <th>Status</th>
                            <th>Reason</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="refunds-tbody">
                        <tr>
                            <td colspan="9">
                                <div class="loading">
                                    <div class="spinner"></div>
                                    <p>Loading refunds...</p>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Refund Details Modal -->
    <div class="modal" id="details-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>↩️ Refund Details</h3>
                <button class="close-btn" onclick="closeModal('details-modal')">&times;</button>
            </div>
            <div id="refund-details-content">
                <!-- Content will be populated dynamically -->
            </div>
        </div>
    </div>

    <!-- Process Refund Modal -->
    <div class="modal" id="process-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>⚙️ Process Refund</h3>
                <button class="close-btn" onclick="closeModal('process-modal')">&times;</button>
            </div>
            <div>
                <input type="hidden" id="process-refund-id">
                
                <div class="form-section">
                    <div class="form-section-title">Refund Action</div>
                    <div class="radio-group">
                        <div class="radio-option">
                            <input type="radio" id="action-approve" name="action" value="approved" checked>
                            <label for="action-approve">✅ Approve Refund</label>
                        </div>
                        <div class="radio-option">
                            <input type="radio" id="action-reject" name="action" value="rejected">
                            <label for="action-reject">❌ Reject Refund</label>
                        </div>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 15px;">
                    <label>Refund Amount</label>
                    <input type="number" class="form-control" id="process-amount" step="0.01" placeholder="Enter refund amount">
                </div>

                <div class="form-group" style="margin-bottom: 15px;">
                    <label>Refund Method</label>
                    <select class="form-control" id="process-method">
                        <option value="">Select Method</option>
                        <option value="original">Original Payment Method</option>
                        <option value="bank">Bank Transfer</option>
                        <option value="wallet">Wallet Credit</option>
                        <option value="cash">Cash</option>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom: 15px;">
                    <label>Processing Notes</label>
                    <textarea class="form-control" id="process-notes" rows="3" placeholder="Add processing notes..."></textarea>
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label>Admin Remarks</label>
                    <textarea class="form-control" id="process-remarks" rows="2" placeholder="Internal notes (not visible to customer)"></textarea>
                </div>

                <button class="btn btn-success" onclick="processRefund()">✓ Process Refund</button>
                <button class="btn btn-secondary" onclick="closeModal('process-modal')">Cancel</button>
            </div>
        </div>
    </div>

    <!-- Mark Completed Modal -->
    <div class="modal" id="complete-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>✅ Mark Refund as Completed</h3>
                <button class="close-btn" onclick="closeModal('complete-modal')">&times;</button>
            </div>
            <div>
                <input type="hidden" id="complete-refund-id">

                <div class="form-group" style="margin-bottom: 15px;">
                    <label>Transaction Reference Number</label>
                    <input type="text" class="form-control" id="complete-reference" placeholder="Enter transaction/reference number">
                </div>

                <div class="form-group" style="margin-bottom: 15px;">
                    <label>Completion Date</label>
                    <input type="date" class="form-control" id="complete-date">
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label>Completion Notes</label>
                    <textarea class="form-control" id="complete-notes" rows="3" placeholder="Add completion notes..."></textarea>
                </div>

                <button class="btn btn-success" onclick="markCompleted()">✓ Mark Completed</button>
                <button class="btn btn-secondary" onclick="closeModal('complete-modal')">Cancel</button>
            </div>
        </div>
    </div>

    <script>
        let allRefunds = [];
        let currentTab = 'all';

        // Load refunds on page load
        document.addEventListener('DOMContentLoaded', function() {
            loadRefunds();
            
            // Set today's date for completion
            document.getElementById('complete-date').valueAsDate = new Date();
        });

        // Load refunds from database
        function loadRefunds() {
            fetch('fetch_refunds.php')
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        allRefunds = data.refunds;
                        updateStats(data.stats);
                        renderRefunds();
                    } else {
                        showError('Failed to load refunds');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    showError('Error loading refunds');
                });
        }

        // Update statistics
        function updateStats(stats) {
            document.getElementById('stat-pending-amount').textContent = '₹' + formatAmount(stats.pending_amount || 0);
            document.getElementById('stat-pending-count').textContent = stats.pending_count || 0;
            document.getElementById('stat-approved-amount').textContent = '₹' + formatAmount(stats.approved_amount || 0);
            document.getElementById('stat-approved-count').textContent = stats.approved_count || 0;
            document.getElementById('stat-processing-amount').textContent = '₹' + formatAmount(stats.processing_amount || 0);
            document.getElementById('stat-processing-count').textContent = stats.processing_count || 0;
            document.getElementById('stat-completed-amount').textContent = '₹' + formatAmount(stats.completed_amount || 0);
            document.getElementById('stat-completed-count').textContent = stats.completed_count || 0;
            document.getElementById('stat-rejected-amount').textContent = '₹' + formatAmount(stats.rejected_amount || 0);
            document.getElementById('stat-rejected-count').textContent = stats.rejected_count || 0;
        }

        // Render refunds table
        function renderRefunds() {
            const tbody = document.getElementById('refunds-tbody');
            
            let filteredRefunds = allRefunds.filter(refund => {
                // Tab filter
                if (currentTab !== 'all' && refund.status !== currentTab) return false;
                
                // Other filters
                const searchTerm = document.getElementById('search-input').value.toLowerCase();
                if (searchTerm && !matchesSearch(refund, searchTerm)) return false;
                
                const statusFilter = document.getElementById('filter-status').value;
                if (statusFilter && refund.status !== statusFilter) return false;
                
                const typeFilter = document.getElementById('filter-type').value;
                if (typeFilter && refund.refund_type !== typeFilter) return false;
                
                return true;
            });

            if (filteredRefunds.length === 0) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="9">
                            <div class="empty-state">
                                <div class="empty-state-icon">↩️</div>
                                <h3>No Refunds Found</h3>
                                <p>No refund requests match your current filters.</p>
                            </div>
                        </td>
                    </tr>
                `;
                return;
            }

            let html = '';
            filteredRefunds.forEach(refund => {
                html += `
                    <tr>
                        <td><strong>${refund.refund_number || '#' + refund.id}</strong></td>
                        <td><strong>${refund.order_number || '#' + refund.order_id}</strong></td>
                        <td>
                            <div>${refund.customer_name || 'N/A'}</div>
                            <div style="font-size: 12px; color: #6c757d;">${refund.customer_phone || ''}</div>
                        </td>
                        <td><strong>₹${parseFloat(refund.refund_amount || 0).toFixed(2)}</strong></td>
                        <td><span class="badge badge-${refund.refund_type}">${refund.refund_type === 'full' ? 'Full' : 'Partial'}</span></td>
                        <td><span class="badge badge-${refund.status}">${capitalizeFirst(refund.status)}</span></td>
                        <td><small>${truncate(refund.reason, 30)}</small></td>
                        <td>${formatDate(refund.created_at)}</td>
                        <td>
                            <button class="btn btn-info btn-sm" onclick="viewRefundDetails(${refund.id})" title="View Details">👁️</button>
                            ${refund.status === 'pending' 
                                ? `<button class="btn btn-warning btn-sm" onclick="openProcessModal(${refund.id})" title="Process">⚙️</button>`
                                : ''}
                            ${refund.status === 'approved' || refund.status === 'processing'
                                ? `<button class="btn btn-success btn-sm" onclick="openCompleteModal(${refund.id})" title="Mark Completed">✓</button>`
                                : ''}
                            <a href="../order_management/order_view.php?id=${refund.order_id}" class="btn btn-secondary btn-sm" title="View Order">📦</a>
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

        // Capitalize first letter
        function capitalizeFirst(str) {
            return str.charAt(0).toUpperCase() + str.slice(1);
        }

        // Truncate text
        function truncate(text, length) {
            if (!text) return 'N/A';
            return text.length > length ? text.substring(0, length) + '...' : text;
        }

        // Check if refund matches search
        function matchesSearch(refund, term) {
            return (
                (refund.refund_number && refund.refund_number.toLowerCase().includes(term)) ||
                (refund.order_number && refund.order_number.toLowerCase().includes(term)) ||
                (refund.customer_name && refund.customer_name.toLowerCase().includes(term)) ||
                (refund.customer_phone && refund.customer_phone.toLowerCase().includes(term)) ||
                (refund.reason && refund.reason.toLowerCase().includes(term)) ||
                (refund.id && refund.id.toString().includes(term))
            );
        }

        // Switch tabs
        function switchTab(tab) {
            currentTab = tab;
            
            // Update active tab button
            document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
            event.target.classList.add('active');
            
            renderRefunds();
        }

        // Filter functions
        function filterByStatus(status) {
            document.getElementById('filter-status').value = status === 'all' ? '' : status;
            applyFilters();
        }

        function applyFilters() {
            renderRefunds();
        }

        function resetFilters() {
            document.getElementById('search-input').value = '';
            document.getElementById('filter-status').value = '';
            document.getElementById('filter-type').value = '';
            document.getElementById('filter-date-range').value = 'all';
            currentTab = 'all';
            
            document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
            document.querySelector('.tab-btn').classList.add('active');
            
            renderRefunds();
        }

        // View refund details
        function viewRefundDetails(refundId) {
            const refund = allRefunds.find(r => r.id === refundId);
            if (!refund) return;

            let html = `
                <div class="info-row">
                    <span class="info-label">Refund Number:</span>
                    <span class="info-value">${refund.refund_number || '#' + refund.id}</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Order Number:</span>
                    <span class="info-value">${refund.order_number || '#' + refund.order_id}</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Customer Name:</span>
                    <span class="info-value">${refund.customer_name || 'N/A'}</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Refund Amount:</span>
                    <span class="info-value"><strong>₹${formatAmount(refund.refund_amount)}</strong></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Refund Type:</span>
                    <span class="info-value"><span class="badge badge-${refund.refund_type}">${refund.refund_type === 'full' ? 'Full Refund' : 'Partial Refund'}</span></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Status:</span>
                    <span class="info-value"><span class="badge badge-${refund.status}">${capitalizeFirst(refund.status)}</span></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Reason:</span>
                    <span class="info-value">${refund.reason || 'N/A'}</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Customer Notes:</span>
                    <span class="info-value">${refund.customer_note || 'N/A'}</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Request Date:</span>
                    <span class="info-value">${new Date(refund.created_at).toLocaleString()}</span>
                </div>
            `;

            if (refund.admin_notes) {
                html += `
                    <div class="info-row">
                        <span class="info-label">Admin Notes:</span>
                        <span class="info-value">${refund.admin_notes}</span>
                    </div>
                `;
            }

            if (refund.processed_at) {
                html += `
                    <div class="info-row">
                        <span class="info-label">Processed Date:</span>
                        <span class="info-value">${new Date(refund.processed_at).toLocaleString()}</span>
                    </div>
                `;
            }

            if (refund.completed_at) {
                html += `
                    <div class="info-row">
                        <span class="info-label">Completed Date:</span>
                        <span class="info-value">${new Date(refund.completed_at).toLocaleString()}</span>
                    </div>
                `;
            }

            if (refund.transaction_reference) {
                html += `
                    <div class="info-row">
                        <span class="info-label">Transaction Reference:</span>
                        <span class="info-value">${refund.transaction_reference}</span>
                    </div>
                `;
            }

            document.getElementById('refund-details-content').innerHTML = html;
            document.getElementById('details-modal').classList.add('active');
        }

        // Open process modal
        function openProcessModal(refundId) {
            const refund = allRefunds.find(r => r.id === refundId);
            if (!refund) return;

            document.getElementById('process-refund-id').value = refundId;
            document.getElementById('process-amount').value = refund.refund_amount;
            document.getElementById('process-method').value = '';
            document.getElementById('process-notes').value = '';
            document.getElementById('process-remarks').value = '';
            document.getElementById('action-approve').checked = true;
            
            document.getElementById('process-modal').classList.add('active');
        }

        // Process refund (approve/reject)
        function processRefund() {
            const refundId = document.getElementById('process-refund-id').value;
            const action = document.querySelector('input[name="action"]:checked').value;
            const amount = document.getElementById('process-amount').value;
            const method = document.getElementById('process-method').value;
            const notes = document.getElementById('process-notes').value;
            const remarks = document.getElementById('process-remarks').value;

            if (!amount) {
                showError('Please enter refund amount');
                return;
            }

            if (action === 'approved' && !method) {
                showError('Please select refund method');
                return;
            }

            const formData = new FormData();
            formData.append('refund_id', refundId);
            formData.append('action', action);
            formData.append('amount', amount);
            formData.append('method', method);
            formData.append('notes', notes);
            formData.append('remarks', remarks);

            fetch('process_refund.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showSuccess('Refund processed successfully!');
                    closeModal('process-modal');
                    loadRefunds();
                } else {
                    showError('Failed to process refund: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showError('Error processing refund');
            });
        }

        // Open complete modal
        function openCompleteModal(refundId) {
            document.getElementById('complete-refund-id').value = refundId;
            document.getElementById('complete-reference').value = '';
            document.getElementById('complete-notes').value = '';
            document.getElementById('complete-date').valueAsDate = new Date();
            
            document.getElementById('complete-modal').classList.add('active');
        }

        // Mark refund as completed
        function markCompleted() {
            const refundId = document.getElementById('complete-refund-id').value;
            const reference = document.getElementById('complete-reference').value;
            const date = document.getElementById('complete-date').value;
            const notes = document.getElementById('complete-notes').value;

            if (!reference) {
                showError('Please enter transaction reference number');
                return;
            }

            const formData = new FormData();
            formData.append('refund_id', refundId);
            formData.append('reference', reference);
            formData.append('completion_date', date);
            formData.append('notes', notes);

            fetch('mark_refund_completed.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showSuccess('Refund marked as completed successfully!');
                    closeModal('complete-modal');
                    loadRefunds();
                } else {
                    showError('Failed to mark refund as completed: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showError('Error marking refund as completed');
            });
        }

        // Export refunds
        function exportRefunds() {
            window.location.href = 'export_refunds.php';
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
            loadRefunds();
            showSuccess('Data refreshed successfully!');
        }
    </script>
</body>
</html>
