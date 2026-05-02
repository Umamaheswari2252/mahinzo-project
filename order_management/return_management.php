<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Return Management - Order Management</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Times New Roman', Times, serif;
            background: #f5f5f5;
            min-height: 100vh;
            padding: 20px;
        }

        .container {
            max-width: 1600px;
            margin: 0 auto;
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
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

        .stat-card.requested {
            border-left-color: #ffc107;
            background: linear-gradient(135deg, #fff3cd, #ffeaa7);
        }

        .stat-card.approved {
            border-left-color: #28a745;
            background: linear-gradient(135deg, #d4edda, #c3e6cb);
        }

        .stat-card.picked-up {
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

        .badge-requested {
            background: #fff3cd;
            color: #664d03;
        }

        .badge-approved {
            background: #d1e7dd;
            color: #0f5132;
        }

        .badge-rejected {
            background: #f8d7da;
            color: #842029;
        }

        .badge-picked-up {
            background: #d1ecf1;
            color: #055160;
        }

        .badge-received {
            background: #cfe2ff;
            color: #084298;
        }

        .badge-inspecting {
            background: #e2e3e5;
            color: #383d41;
        }

        .badge-accepted {
            background: #d1e7dd;
            color: #0a3622;
        }

        .badge-completed {
            background: #cff4fc;
            color: #087990;
        }

        .badge-refund-initiated {
            background: #cff4fc;
            color: #055160;
        }

        .badge-rejected-after-inspection {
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

        /* Radio Group */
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
            <h1>🔄 Return Management</h1>
            <div class="header-actions">
                <a href="dashboard.php" class="btn btn-primary">← Back to Dashboard</a>
                <a href="order_master_list.php" class="btn btn-info">📋 View Orders</a>
                <button class="btn btn-success" onclick="exportReturns()">📥 Export</button>
                <button class="btn btn-secondary" onclick="refreshData()">🔄 Refresh</button>
            </div>
        </div>

        <div class="content">
            <!-- Alert Container -->
            <div id="alert-container"></div>

            <!-- Stats Grid -->
            <div class="stats-grid">
                <div class="stat-card requested" onclick="filterByStatus('requested')">
                    <div class="stat-header">
                        <div>
                            <div class="stat-label">Pending Approval</div>
                            <div class="stat-value" id="stat-requested-count">0</div>
                            <div class="stat-subtext">Awaiting review</div>
                        </div>
                        <div class="stat-icon">⏳</div>
                    </div>
                </div>

                <div class="stat-card approved" onclick="filterByStatus('approved')">
                    <div class="stat-header">
                        <div>
                            <div class="stat-label">Approved Returns</div>
                            <div class="stat-value" id="stat-approved-count">0</div>
                            <div class="stat-subtext">Pickup scheduled</div>
                        </div>
                        <div class="stat-icon">✅</div>
                    </div>
                </div>

                <div class="stat-card picked-up" onclick="filterByStatus('picked up')">
                    <div class="stat-header">
                        <div>
                            <div class="stat-label">In Transit</div>
                            <div class="stat-value" id="stat-pickedup-count">0</div>
                            <div class="stat-subtext">Being returned</div>
                        </div>
                        <div class="stat-icon">🚚</div>
                    </div>
                </div>

                <div class="stat-card" onclick="filterByStatus('inspecting')">
                    <div class="stat-header">
                        <div>
                            <div class="stat-label">Under Inspection</div>
                            <div class="stat-value" id="stat-inspecting-count">0</div>
                            <div class="stat-subtext">Quality check</div>
                        </div>
                        <div class="stat-icon">🔍</div>
                    </div>
                </div>

                <div class="stat-card completed" onclick="filterByStatus('completed')">
                    <div class="stat-header">
                        <div>
                            <div class="stat-label">Refund Progress</div>
                            <div class="stat-value" id="stat-completed-count">0</div>
                            <div class="stat-subtext">Initiated or completed</div>
                        </div>
                        <div class="stat-icon">💰</div>
                    </div>
                </div>

                <div class="stat-card rejected" onclick="filterByStatus('rejected')">
                    <div class="stat-header">
                        <div>
                            <div class="stat-label">Rejected</div>
                            <div class="stat-value" id="stat-rejected-count">0</div>
                            <div class="stat-subtext">Not approved</div>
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
                        <input type="text" class="form-control" id="search-input" placeholder="Return ID, Order ID, Customer Name...">
                    </div>
                    <div class="form-group">
                        <label>Return Status</label>
                        <select class="form-control" id="filter-status">
                            <option value="">All Status</option>
                            <option value="requested">Requested</option>
                            <option value="approved">Approved</option>
                            <option value="rejected">Rejected</option>
                            <option value="picked up">Picked Up</option>
                            <option value="received">Received</option>
                            <option value="inspecting">Inspecting</option>
                            <option value="accepted">Accepted</option>
                            <option value="refund initiated">Refund Initiated</option>
                            <option value="rejected after inspection">Rejected After Inspection</option>
                            <option value="completed">Completed</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Return Type</label>
                        <select class="form-control" id="filter-type">
                            <option value="">All Types</option>
                            <option value="Full">Full Return</option>
                            <option value="Partial">Partial Return</option>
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
                <button class="tab-btn active" onclick="switchTab('all', event)">All Returns</button>
                <button class="tab-btn" onclick="switchTab('requested', event)">Pending Approval</button>
                <button class="tab-btn" onclick="switchTab('approved', event)">Approved</button>
                <button class="tab-btn" onclick="switchTab('inspecting', event)">Inspection</button>
            </div>

            <!-- Returns Table -->
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Return ID</th>
                            <th>Order #</th>
                            <th>Customer</th>
                            <th>Return Type</th>
                            <th>Status</th>
                            <th>Reason</th>
                            <th>Refund Amount</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="returns-tbody">
                        <tr>
                            <td colspan="9">
                                <div class="loading">
                                    <div class="spinner"></div>
                                    <p>Loading returns...</p>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Return Details Modal -->
    <div class="modal" id="details-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>🔄 Return Details</h3>
                <button class="close-btn" onclick="closeModal('details-modal')">&times;</button>
            </div>
            <div id="return-details-content"></div>
        </div>
    </div>

    <!-- Approve/Reject Modal -->
    <div class="modal" id="approve-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>✅ Process Return Request</h3>
                <button class="close-btn" onclick="closeModal('approve-modal')">&times;</button>
            </div>
            <div>
                <input type="hidden" id="approve-return-id">
                
                <div class="form-group" style="margin-bottom: 15px;">
                    <label>Action</label>
                    <div class="radio-group">
                        <div class="radio-option">
                            <input type="radio" id="action-approve" name="action" value="approved" checked>
                            <label for="action-approve">✅ Approve Return</label>
                        </div>
                        <div class="radio-option">
                            <input type="radio" id="action-reject" name="action" value="rejected">
                            <label for="action-reject">❌ Reject Return</label>
                        </div>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 15px;">
                    <label>Pickup Date</label>
                    <input type="date" class="form-control" id="approve-pickup-date">
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label>Notes</label>
                    <textarea class="form-control" id="approve-notes" rows="3" placeholder="Add processing notes..."></textarea>
                </div>

                <button class="btn btn-success" onclick="processReturn()">✓ Process Return</button>
                <button class="btn btn-secondary" onclick="closeModal('approve-modal')">Cancel</button>
            </div>
        </div>
    </div>

    <!-- Mark Received Modal -->
    <div class="modal" id="received-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>📦 Mark as Received</h3>
                <button class="close-btn" onclick="closeModal('received-modal')">&times;</button>
            </div>
            <div>
                <input type="hidden" id="received-return-id">

                <div class="form-group" style="margin-bottom: 15px;">
                    <label>Condition</label>
                    <select class="form-control" id="received-condition">
                        <option value="New">New/Unused</option>
                        <option value="Used">Used</option>
                        <option value="Damaged">Damaged</option>
                    </select>
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label>Inspection Notes</label>
                    <textarea class="form-control" id="received-notes" rows="3" placeholder="Product condition details..."></textarea>
                </div>

                <button class="btn btn-success" onclick="markReceived()">✓ Mark Received</button>
                <button class="btn btn-secondary" onclick="closeModal('received-modal')">Cancel</button>
            </div>
        </div>
    </div>

    <!-- Complete Inspection Modal -->
    <div class="modal" id="inspection-modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3>🔍 Complete Inspection</h3>
                <button class="close-btn" onclick="closeModal('inspection-modal')">&times;</button>
            </div>
            <div>
                <input type="hidden" id="inspection-return-id">

                <div class="form-group" style="margin-bottom: 15px;">
                    <label>Inspection Result</label>
                    <div class="radio-group">
                        <div class="radio-option">
                            <input type="radio" id="result-accepted" name="result" value="accepted" checked>
                            <label for="result-accepted">✅ Accepted</label>
                        </div>
                        <div class="radio-option">
                            <input type="radio" id="result-rejected" name="result" value="rejected after inspection">
                            <label for="result-rejected">❌ Rejected</label>
                        </div>
                    </div>
                </div>

                <div class="form-group" style="margin-bottom: 15px;">
                    <label>Refund Amount</label>
                    <input type="number" class="form-control" id="inspection-refund" step="0.01" placeholder="Enter refund amount">
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label>Inspection Notes</label>
                    <textarea class="form-control" id="inspection-notes" rows="3" placeholder="Inspection findings..."></textarea>
                </div>

                <button class="btn btn-success" onclick="completeInspection()">✓ Complete Inspection</button>
                <button class="btn btn-secondary" onclick="closeModal('inspection-modal')">Cancel</button>
            </div>
        </div>
    </div>

    <script>
        let allReturns = [];
        let currentTab = 'all';

        document.addEventListener('DOMContentLoaded', function() {
            loadReturns();
            
            // Set today's date for pickup
            document.getElementById('approve-pickup-date').valueAsDate = new Date();
        });

        function loadReturns() {
            fetch('fetch_returns.php')
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        allReturns = data.returns;
                        updateStats(data.stats);
                        renderReturns();
                    } else {
                        showError('Failed to load returns');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    showError('Error loading returns');
                });
        }

        function updateStats(stats) {
            document.getElementById('stat-requested-count').textContent = stats.requested_count || 0;
            document.getElementById('stat-approved-count').textContent = stats.approved_count || 0;
            document.getElementById('stat-pickedup-count').textContent = stats.pickedup_count || 0;
            document.getElementById('stat-inspecting-count').textContent = stats.inspecting_count || 0;
            document.getElementById('stat-completed-count').textContent = stats.completed_count || 0;
            document.getElementById('stat-rejected-count').textContent = stats.rejected_count || 0;
        }

        function renderReturns() {
            const tbody = document.getElementById('returns-tbody');
            
            let filteredReturns = allReturns.filter(ret => {
                const normalizedStatus = getStatusKey(ret);
                if (currentTab !== 'all' && normalizedStatus !== currentTab) return false;
                
                const searchTerm = document.getElementById('search-input').value.toLowerCase();
                if (searchTerm && !matchesSearch(ret, searchTerm)) return false;
                
                const statusFilter = document.getElementById('filter-status').value;
                if (statusFilter && !matchesStatusFilter(normalizedStatus, statusFilter)) return false;
                
                const typeFilter = document.getElementById('filter-type').value;
                if (typeFilter && ret.return_type !== typeFilter) return false;

                const dateRange = document.getElementById('filter-date-range').value;
                if (!matchesDateRange(ret.requested_at, dateRange)) return false;
                
                return true;
            });

            if (filteredReturns.length === 0) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="9">
                            <div class="empty-state">
                                <div class="empty-state-icon">🔄</div>
                                <h3>No Returns Found</h3>
                                <p>No return requests match your current filters.</p>
                            </div>
                        </td>
                    </tr>
                `;
                return;
            }

            let html = '';
            filteredReturns.forEach(ret => {
                const statusClass = getStatusClass(ret);
                html += `
                    <tr>
                        <td><strong>${ret.return_number || '#' + ret.id}</strong></td>
                        <td><strong>${ret.order_number || '#' + ret.order_id}</strong></td>
                        <td>
                            <div>${ret.customer_name || 'N/A'}</div>
                            <div style="font-size: 12px; color: #6c757d;">${ret.customer_phone || ''}</div>
                        </td>
                        <td><span class="badge badge-${ret.return_type.toLowerCase()}">${ret.return_type}</span></td>
                        <td><span class="badge badge-${statusClass}">${ret.return_status}</span></td>
                        <td><small>${truncate(ret.return_reason, 30)}</small></td>
                        <td><strong>₹${parseFloat(ret.refund_amount || 0).toFixed(2)}</strong></td>
                        <td>${formatDate(ret.requested_at)}</td>
                        <td>
                            <button class="btn btn-info btn-sm" onclick="viewReturnDetails(${ret.id})" title="View Details">👁️</button>
                            ${getStatusKey(ret) === 'requested' 
                                ? `<button class="btn btn-warning btn-sm" onclick="openApproveModal(${ret.id})" title="Process">⚙️</button>`
                                : ''}
                            ${['approved', 'picked_up'].includes(getStatusKey(ret))
                                ? `<button class="btn btn-success btn-sm" onclick="openReceivedModal(${ret.id})" title="Mark Received">📦</button>`
                                : ''}
                            ${getStatusKey(ret) === 'inspecting'
                                ? `<button class="btn btn-success btn-sm" onclick="openInspectionModal(${ret.id})" title="Complete Inspection">🔍</button>`
                                : ''}
                            <a href="order_view.php?id=${ret.order_id}" class="btn btn-secondary btn-sm" title="View Order">📦</a>
                        </td>
                    </tr>
                `;
            });

            tbody.innerHTML = html;
        }

        function formatDate(dateString) {
            if (!dateString) return 'N/A';
            const date = new Date(dateString);
            if (Number.isNaN(date.getTime())) return 'N/A';
            return date.toLocaleDateString() + '<br><small>' + date.toLocaleTimeString('en-US', {hour: '2-digit', minute:'2-digit'}) + '</small>';
        }

        function truncate(text, length) {
            if (!text) return 'N/A';
            return text.length > length ? text.substring(0, length) + '...' : text;
        }

        function matchesSearch(ret, term) {
            return (
                (ret.return_number && ret.return_number.toLowerCase().includes(term)) ||
                (ret.order_number && ret.order_number.toLowerCase().includes(term)) ||
                (ret.customer_name && ret.customer_name.toLowerCase().includes(term)) ||
                (ret.return_reason && ret.return_reason.toLowerCase().includes(term))
            );
        }

        function getStatusKey(ret) {
            return (ret.status_key || ret.return_status || '')
                .toLowerCase()
                .trim()
                .replace(/[\s-]+/g, '_');
        }

        function getStatusClass(ret) {
            return getStatusKey(ret).replace(/_/g, '-');
        }

        function matchesStatusFilter(statusKey, filterValue) {
            const filterKey = String(filterValue || '')
                .toLowerCase()
                .trim()
                .replace(/[\s-]+/g, '_');

            if (!filterKey) {
                return true;
            }

            if (filterKey === 'completed') {
                return ['completed', 'accepted', 'refund_initiated'].includes(statusKey);
            }

            if (filterKey === 'rejected') {
                return ['rejected', 'rejected_after_inspection'].includes(statusKey);
            }

            return statusKey === filterKey;
        }

        function matchesDateRange(dateString, range) {
            if (!dateString || !range || range === 'all') {
                return true;
            }

            const date = new Date(dateString);
            if (Number.isNaN(date.getTime())) {
                return false;
            }

            const now = new Date();
            const startOfToday = new Date(now.getFullYear(), now.getMonth(), now.getDate());

            if (range === 'today') {
                return date >= startOfToday;
            }

            if (range === 'week') {
                const startOfWeek = new Date(startOfToday);
                startOfWeek.setDate(startOfWeek.getDate() - startOfWeek.getDay());
                return date >= startOfWeek;
            }

            if (range === 'month') {
                const startOfMonth = new Date(now.getFullYear(), now.getMonth(), 1);
                return date >= startOfMonth;
            }

            return true;
        }

        function switchTab(tab, event) {
            currentTab = tab;
            document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
            if (event && event.target) {
                event.target.classList.add('active');
            }
            renderReturns();
        }

        function filterByStatus(status) {
            document.getElementById('filter-status').value = status;
            currentTab = 'all';
            document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
            document.querySelector('.tab-btn').classList.add('active');
            applyFilters();
        }

        function applyFilters() {
            renderReturns();
        }

        function resetFilters() {
            document.getElementById('search-input').value = '';
            document.getElementById('filter-status').value = '';
            document.getElementById('filter-type').value = '';
            document.getElementById('filter-date-range').value = 'all';
            currentTab = 'all';
            document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
            document.querySelector('.tab-btn').classList.add('active');
            renderReturns();
        }

        function viewReturnDetails(returnId) {
            const ret = allReturns.find(r => r.id === returnId);
            if (!ret) return;

            let html = `
                <div class="info-row">
                    <span class="info-label">Return Number:</span>
                    <span class="info-value">${ret.return_number || '#' + ret.id}</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Order Number:</span>
                    <span class="info-value">${ret.order_number || '#' + ret.order_id}</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Customer:</span>
                    <span class="info-value">${ret.customer_name || 'N/A'}</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Return Type:</span>
                    <span class="info-value">${ret.return_type}</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Status:</span>
                    <span class="info-value"><span class="badge badge-${getStatusClass(ret)}">${ret.return_status}</span></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Reason:</span>
                    <span class="info-value">${ret.return_reason || 'N/A'}</span>
                </div>
                <div class="info-row">
                    <span class="info-label">Refund Amount:</span>
                    <span class="info-value"><strong>₹${parseFloat(ret.refund_amount || 0).toFixed(2)}</strong></span>
                </div>
                <div class="info-row">
                    <span class="info-label">Requested Date:</span>
                    <span class="info-value">${new Date(ret.requested_at).toLocaleString()}</span>
                </div>
            `;

            if (ret.customer_notes) {
                html += `
                    <div class="info-row">
                        <span class="info-label">Customer Notes:</span>
                        <span class="info-value">${ret.customer_notes}</span>
                    </div>
                `;
            }

            if (ret.admin_notes) {
                html += `
                    <div class="info-row">
                        <span class="info-label">Admin Notes:</span>
                        <span class="info-value">${ret.admin_notes}</span>
                    </div>
                `;
            }

            document.getElementById('return-details-content').innerHTML = html;
            document.getElementById('details-modal').classList.add('active');
        }

        function openApproveModal(returnId) {
            document.getElementById('approve-return-id').value = returnId;
            document.getElementById('approve-notes').value = '';
            document.getElementById('action-approve').checked = true;
            document.getElementById('approve-pickup-date').valueAsDate = new Date();
            document.getElementById('approve-modal').classList.add('active');
        }

        function processReturn() {
            const returnId = document.getElementById('approve-return-id').value;
            const action = document.querySelector('input[name="action"]:checked').value;
            const pickupDate = document.getElementById('approve-pickup-date').value;
            const notes = document.getElementById('approve-notes').value;

            const formData = new FormData();
            formData.append('return_id', returnId);
            formData.append('action', action);
            formData.append('pickup_date', pickupDate);
            formData.append('notes', notes);

            fetch('process_return.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showSuccess(data.message || 'Return processed successfully!');
                    closeModal('approve-modal');
                    loadReturns();
                } else {
                    showError('Failed to process return: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showError('Error processing return');
            });
        }

        function openReceivedModal(returnId) {
            document.getElementById('received-return-id').value = returnId;
            document.getElementById('received-condition').value = 'New';
            document.getElementById('received-notes').value = '';
            document.getElementById('received-modal').classList.add('active');
        }

        function markReceived() {
            const returnId = document.getElementById('received-return-id').value;
            const condition = document.getElementById('received-condition').value;
            const notes = document.getElementById('received-notes').value;

            const formData = new FormData();
            formData.append('return_id', returnId);
            formData.append('condition', condition);
            formData.append('notes', notes);

            fetch('mark_return_received.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showSuccess(data.message || 'Return marked as received!');
                    closeModal('received-modal');
                    loadReturns();
                } else {
                    showError('Failed to mark return: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showError('Error marking return');
            });
        }

        function openInspectionModal(returnId) {
            const ret = allReturns.find(r => r.id === returnId);
            document.getElementById('inspection-return-id').value = returnId;
            document.getElementById('inspection-refund').value = ret.refund_amount || 0;
            document.getElementById('inspection-notes').value = '';
            document.getElementById('result-accepted').checked = true;
            document.getElementById('inspection-modal').classList.add('active');
        }

        function completeInspection() {
            const returnId = document.getElementById('inspection-return-id').value;
            const result = document.querySelector('input[name="result"]:checked').value;
            const refundAmount = document.getElementById('inspection-refund').value;
            const notes = document.getElementById('inspection-notes').value;

            const formData = new FormData();
            formData.append('return_id', returnId);
            formData.append('result', result);
            formData.append('refund_amount', refundAmount);
            formData.append('notes', notes);

            fetch('complete_return_inspection.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showSuccess(data.message || 'Inspection completed successfully!');
                    closeModal('inspection-modal');
                    loadReturns();
                } else {
                    showError('Failed to complete inspection: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showError('Error completing inspection');
            });
        }

        function exportReturns() {
            window.location.href = 'export_returns.php';
        }

        function closeModal(modalId) {
            document.getElementById(modalId).classList.remove('active');
        }

        function showSuccess(message) {
            showAlert(message, 'success');
        }

        function showError(message) {
            showAlert(message, 'danger');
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

        function refreshData() {
            loadReturns();
            showSuccess('Data refreshed successfully!');
        }
    </script>
</body>
</html>
