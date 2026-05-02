<?php
require_once '../db.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Cancellation Management - Mahinzo</title>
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

        .header h1 {
            font-size: 28px;
            font-weight: 600;
            margin-bottom: 5px;
        }

        .header p {
            opacity: 0.95;
            font-size: 14px;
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
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.12);
        }

        .stat-card.customer { border-left-color: #667eea; }
        .stat-card.admin { border-left-color: #764ba2; }
        .stat-card.system { border-left-color: #f59e0b; }
        .stat-card.refunded { border-left-color: #10b981; }
        .stat-card.rejected { border-left-color: #ef4444; }
        .stat-card.total { border-left-color: #6366f1; }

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

        .filter-group {
            display: flex;
            flex-direction: column;
        }

        .filter-group label {
            font-size: 13px;
            font-weight: 500;
            color: #555;
            margin-bottom: 5px;
        }

        .filter-group input,
        .filter-group select {
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 14px;
            transition: border-color 0.3s;
        }

        .filter-group input:focus,
        .filter-group select:focus {
            outline: none;
            border-color: #667eea;
        }

        .action-buttons {
            display: flex;
            gap: 10px;
            margin-top: 15px;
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

        .btn-secondary {
            background: #f3f4f6;
            color: #374151;
        }

        .btn-secondary:hover {
            background: #e5e7eb;
        }

        .btn-success {
            background: #10b981;
            color: white;
        }

        .btn-success:hover {
            background: #059669;
        }

        .btn-danger {
            background: #ef4444;
            color: white;
        }

        .btn-danger:hover {
            background: #dc2626;
        }

        .tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            border-bottom: 2px solid #e5e7eb;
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
        }

        .tab.active {
            color: #667eea;
            border-bottom-color: #667eea;
        }

        .tab:hover {
            color: #667eea;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        thead th {
            background: #f9fafb;
            padding: 12px;
            text-align: left;
            font-size: 13px;
            font-weight: 600;
            color: #374151;
            border-bottom: 2px solid #e5e7eb;
        }

        tbody td {
            padding: 12px;
            border-bottom: 1px solid #f3f4f6;
            font-size: 14px;
        }

        tbody tr:hover {
            background: #f9fafb;
        }

        .badge {
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 500;
        }

        .badge-customer { background: #dbeafe; color: #1e40af; }
        .badge-admin { background: #ede9fe; color: #6b21a8; }
        .badge-system { background: #fef3c7; color: #92400e; }
        .badge-pending { background: #fef3c7; color: #92400e; }
        .badge-approved { background: #d1fae5; color: #065f46; }
        .badge-refunded { background: #d1fae5; color: #065f46; }
        .badge-rejected { background: #fee2e2; color: #991b1b; }

        .action-btn {
            padding: 6px 12px;
            font-size: 12px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            margin-right: 5px;
            transition: all 0.2s;
        }

        .action-btn-view {
            background: #667eea;
            color: white;
        }

        .action-btn-view:hover {
            background: #5567d8;
        }

        .action-btn-approve {
            background: #10b981;
            color: white;
        }

        .action-btn-approve:hover {
            background: #059669;
        }

        .action-btn-reject {
            background: #ef4444;
            color: white;
        }

        .action-btn-reject:hover {
            background: #dc2626;
        }

        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            z-index: 1000;
            overflow-y: auto;
        }

        .modal.active {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background: white;
            padding: 30px;
            border-radius: 10px;
            max-width: 600px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #e5e7eb;
        }

        .modal-header h2 {
            font-size: 20px;
            color: #111827;
        }

        .close-modal {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: #9ca3af;
        }

        .close-modal:hover {
            color: #374151;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            font-size: 14px;
            font-weight: 500;
            color: #374151;
            margin-bottom: 8px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            font-size: 14px;
        }

        .form-group textarea {
            resize: vertical;
            min-height: 100px;
        }

        .info-row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #f3f4f6;
        }

        .info-row label {
            font-weight: 500;
            color: #6b7280;
        }

        .info-row span {
            color: #111827;
        }

        .alert {
            padding: 12px 16px;
            border-radius: 6px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .alert-success {
            background: #d1fae5;
            color: #065f46;
            border-left: 4px solid #10b981;
        }

        .alert-error {
            background: #fee2e2;
            color: #991b1b;
            border-left: 4px solid #ef4444;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #9ca3af;
        }

        .empty-state svg {
            width: 80px;
            height: 80px;
            margin-bottom: 15px;
            opacity: 0.5;
        }

        .empty-state h3 {
            font-size: 18px;
            margin-bottom: 8px;
        }

        .empty-state p {
            font-size: 14px;
        }

        .loading {
            text-align: center;
            padding: 40px;
            color: #9ca3af;
        }

        .loading::after {
            content: '●';
            animation: loading 1.2s infinite;
            font-size: 20px;
        }

        @keyframes loading {
            0%, 100% { opacity: 0.2; }
            50% { opacity: 1; }
        }
    </style>
</head>
<body>
    <div class="header">
        <div style="display: flex; justify-content: space-between; align-items: center;">
            <div>
                <h1>📋 Order Cancellation Management</h1>
                <p>Manage order cancellations, process refunds, and analyze cancellation trends</p>
            </div>
            <a href="dashboard.php" style="background: rgba(255,255,255,0.2); color: white; padding: 12px 24px; border-radius: 8px; text-decoration: none; font-weight: 600; transition: all 0.3s;" onmouseover="this.style.background='rgba(255,255,255,0.3)'" onmouseout="this.style.background='rgba(255,255,255,0.2)'">
                ← Back to Dashboard
            </a>
        </div>
    </div>

    <div class="container">
        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card customer" onclick="filterBySource('customer')">
                <h3 id="customer-count">0</h3>
                <p>Customer Cancelled</p>
            </div>
            <div class="stat-card admin" onclick="filterBySource('admin')">
                <h3 id="admin-count">0</h3>
                <p>Admin Cancelled</p>
            </div>
            <div class="stat-card system" onclick="filterBySource('system')">
                <h3 id="system-count">0</h3>
                <p>System Cancelled</p>
            </div>
            <div class="stat-card refunded" onclick="filterByStatus('refunded')">
                <h3 id="refunded-count">0</h3>
                <p>Refunded</p>
            </div>
            <div class="stat-card rejected" onclick="filterByStatus('rejected')">
                <h3 id="rejected-count">0</h3>
                <p>Rejected</p>
            </div>
            <div class="stat-card total">
                <h3 id="total-count">0</h3>
                <p>Total Cancellations</p>
            </div>
        </div>

        <!-- Filters Section -->
        <div class="content-box">
            <div class="filters-section">
                <div class="filter-group">
                    <label>Search</label>
                    <input type="text" id="search-input" placeholder="Order ID, Customer Name...">
                </div>
                <div class="filter-group">
                    <label>Cancellation Source</label>
                    <select id="source-filter">
                        <option value="">All Sources</option>
                        <option value="customer">Customer</option>
                        <option value="admin">Admin</option>
                        <option value="system">System (Auto)</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Status</label>
                    <select id="status-filter">
                        <option value="">All Statuses</option>
                        <option value="pending">Pending Approval</option>
                        <option value="approved">Approved</option>
                        <option value="refunded">Refunded</option>
                        <option value="rejected">Rejected</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Reason Category</label>
                    <select id="category-filter">
                        <option value="">All Categories</option>
                        <option value="changed_mind">Changed Mind</option>
                        <option value="product_issue">Product Issue</option>
                        <option value="delivery_delay">Delivery Delay</option>
                        <option value="payment_failed">Payment Failed</option>
                        <option value="out_of_stock">Out of Stock</option>
                        <option value="duplicate_order">Duplicate Order</option>
                        <option value="fraud">Suspected Fraud</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Date From</label>
                    <input type="date" id="date-from">
                </div>
                <div class="filter-group">
                    <label>Date To</label>
                    <input type="date" id="date-to">
                </div>
            </div>
            <div class="action-buttons">
                <button class="btn btn-primary" onclick="loadCancellations()">🔍 Apply Filters</button>
                <button class="btn btn-secondary" onclick="resetFilters()">↻ Reset</button>
                <button class="btn btn-success" onclick="exportCancellations()">📥 Export CSV</button>
            </div>
        </div>

        <!-- Tabs -->
        <div class="tabs">
            <button class="tab active" data-tab="all" onclick="switchTab('all')">All Cancellations</button>
            <button class="tab" data-tab="pending" onclick="switchTab('pending')">Pending Approval</button>
            <button class="tab" data-tab="customer" onclick="switchTab('customer')">Customer Initiated</button>
            <button class="tab" data-tab="system" onclick="switchTab('system')">System Auto-Cancel</button>
        </div>

        <!-- Cancellations Table -->
        <div class="content-box">
            <div id="alert-container"></div>
            <div id="table-container">
                <div class="loading">Loading cancellations</div>
            </div>
        </div>
    </div>

    <!-- View Details Modal -->
    <div id="detailsModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Cancellation Details</h2>
                <button class="close-modal" onclick="closeModal('detailsModal')">&times;</button>
            </div>
            <div id="details-content">
                <!-- Content will be loaded dynamically -->
            </div>
        </div>
    </div>

    <!-- Approve/Reject Modal -->
    <div id="processModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Process Cancellation</h2>
                <button class="close-modal" onclick="closeModal('processModal')">&times;</button>
            </div>
            <form id="process-form">
                <input type="hidden" id="process-cancellation-id">
                <input type="hidden" id="process-action">
                
                <div class="form-group">
                    <label>Order Number</label>
                    <input type="text" id="process-order-number" readonly>
                </div>

                <div class="form-group">
                    <label>Customer</label>
                    <input type="text" id="process-customer-name" readonly>
                </div>

                <div class="form-group">
                    <label>Action</label>
                    <select id="process-decision" required>
                        <option value="">Select Action</option>
                        <option value="approved">Approve Cancellation</option>
                        <option value="rejected">Reject Cancellation</option>
                    </select>
                </div>

                <div class="form-group" id="refund-amount-group" style="display: none;">
                    <label>Refund Amount (₹)</label>
                    <input type="number" id="process-refund-amount" step="0.01" min="0">
                </div>

                <div class="form-group">
                    <label>Admin Notes</label>
                    <textarea id="process-notes" placeholder="Reason for approval/rejection..."></textarea>
                </div>

                <div class="action-buttons">
                    <button type="submit" class="btn btn-primary">Submit</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('processModal')">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Manual Cancel Order Modal -->
    <div id="cancelModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Cancel Order</h2>
                <button class="close-modal" onclick="closeModal('cancelModal')">&times;</button>
            </div>
            <form id="cancel-form">
                <div class="form-group">
                    <label>Order ID</label>
                    <input type="number" id="cancel-order-id" required placeholder="Enter Order ID">
                </div>

                <div class="form-group">
                    <label>Cancellation Reason Category *</label>
                    <select id="cancel-reason-category" required>
                        <option value="">Select Category</option>
                        <option value="changed_mind">Changed Mind</option>
                        <option value="product_issue">Product Issue</option>
                        <option value="delivery_delay">Delivery Delay</option>
                        <option value="payment_failed">Payment Failed</option>
                        <option value="out_of_stock">Out of Stock</option>
                        <option value="duplicate_order">Duplicate Order</option>
                        <option value="fraud">Suspected Fraud</option>
                        <option value="other">Other</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Detailed Reason *</label>
                    <textarea id="cancel-reason" required placeholder="Explain the cancellation reason..."></textarea>
                </div>

                <div class="form-group">
                    <label>Initiate Refund?</label>
                    <select id="cancel-initiate-refund">
                        <option value="yes">Yes - Initiate Full Refund</option>
                        <option value="no">No - No Refund Required</option>
                    </select>
                </div>

                <div class="action-buttons">
                    <button type="submit" class="btn btn-danger">Cancel Order</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('cancelModal')">Close</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        let allCancellations = [];
        let currentTab = 'all';

        // Load cancellations on page load
        document.addEventListener('DOMContentLoaded', function() {
            loadCancellations();

            // Add filter event listeners
            document.getElementById('search-input').addEventListener('keyup', loadCancellations);
            document.getElementById('source-filter').addEventListener('change', loadCancellations);
            document.getElementById('status-filter').addEventListener('change', loadCancellations);
            document.getElementById('category-filter').addEventListener('change', loadCancellations);

            // Form submit handlers
            document.getElementById('process-form').addEventListener('submit', processCancellation);
            document.getElementById('cancel-form').addEventListener('submit', cancelOrder);

            // Show refund amount field when approving
            document.getElementById('process-decision').addEventListener('change', function() {
                const refundGroup = document.getElementById('refund-amount-group');
                refundGroup.style.display = this.value === 'approved' ? 'block' : 'none';
            });
        });

        async function loadCancellations() {
            const tableContainer = document.getElementById('table-container');
            tableContainer.innerHTML = '<div class="loading">Loading cancellations</div>';

            try {
                const response = await fetch('fetch_cancellations.php');
                const data = await response.json();

                if (!data.success) {
                    throw new Error(data.message || 'Failed to load cancellations');
                }

                allCancellations = data.cancellations;
                updateStats(data.stats);
                renderCancellations();

            } catch (error) {
                tableContainer.innerHTML = `
                    <div class="empty-state">
                        <h3>Error Loading Data</h3>
                        <p>${error.message}</p>
                    </div>
                `;
            }
        }

        function updateStats(stats) {
            document.getElementById('customer-count').textContent = stats.customer_count || 0;
            document.getElementById('admin-count').textContent = stats.admin_count || 0;
            document.getElementById('system-count').textContent = stats.system_count || 0;
            document.getElementById('refunded-count').textContent = stats.refunded_count || 0;
            document.getElementById('rejected-count').textContent = stats.rejected_count || 0;
            document.getElementById('total-count').textContent = stats.total_count || 0;
        }

        function renderCancellations() {
            const tableContainer = document.getElementById('table-container');
            
            // Apply filters
            let filtered = allCancellations.filter(cancellation => {
                const searchTerm = document.getElementById('search-input').value.toLowerCase();
                const sourceFilter = document.getElementById('source-filter').value;
                const statusFilter = document.getElementById('status-filter').value;
                const categoryFilter = document.getElementById('category-filter').value;
                const dateFrom = document.getElementById('date-from').value;
                const dateTo = document.getElementById('date-to').value;

                // Tab filter
                if (currentTab !== 'all') {
                    if (currentTab === 'pending' && cancellation.status !== 'Pending') return false;
                    if (currentTab === 'customer' && cancellation.cancelled_by !== 'customer') return false;
                    if (currentTab === 'system' && cancellation.cancelled_by !== 'system') return false;
                }

                // Search filter
                if (searchTerm && !cancellation.order_number.toLowerCase().includes(searchTerm) &&
                    !cancellation.customer_name.toLowerCase().includes(searchTerm)) {
                    return false;
                }

                // Source filter
                if (sourceFilter && cancellation.cancelled_by !== sourceFilter) return false;

                // Status filter
                if (statusFilter && cancellation.status.toLowerCase() !== statusFilter) return false;

                // Category filter
                if (categoryFilter && cancellation.reason_category !== categoryFilter) return false;

                // Date filters
                if (dateFrom && new Date(cancellation.cancelled_at) < new Date(dateFrom)) return false;
                if (dateTo && new Date(cancellation.cancelled_at) > new Date(dateTo + ' 23:59:59')) return false;

                return true;
            });

            if (filtered.length === 0) {
                tableContainer.innerHTML = `
                    <div class="empty-state">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                        <h3>No Cancellations Found</h3>
                        <p>Try adjusting your filters or check back later</p>
                    </div>
                `;
                return;
            }

            let html = `
                <table>
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Customer</th>
                            <th>Source</th>
                            <th>Status</th>
                            <th>Reason Category</th>
                            <th>Refund Amount</th>
                            <th>Cancelled Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
            `;

            filtered.forEach(cancellation => {
                const sourceBadge = getBadgeClass(cancellation.cancelled_by);
                const statusBadge = getStatusBadge(cancellation.status);
                
                html += `
                    <tr>
                        <td><strong>${cancellation.order_number}</strong></td>
                        <td>
                            ${cancellation.customer_name}<br>
                            <small style="color: #6b7280;">${cancellation.customer_phone}</small>
                        </td>
                        <td><span class="badge ${sourceBadge}">${formatSource(cancellation.cancelled_by)}</span></td>
                        <td><span class="badge ${statusBadge}">${cancellation.status}</span></td>
                        <td>${formatCategory(cancellation.reason_category)}</td>
                        <td><strong>₹${parseFloat(cancellation.refund_amount || 0).toFixed(2)}</strong></td>
                        <td>${formatDate(cancellation.cancelled_at)}</td>
                        <td>
                            <button class="action-btn action-btn-view" onclick='viewCancellationDetails(${JSON.stringify(cancellation)})'>
                                View
                            </button>
                            ${cancellation.status === 'Pending' ? `
                                <button class="action-btn action-btn-approve" onclick='openProcessModal(${JSON.stringify(cancellation)})'>
                                    Process
                                </button>
                            ` : ''}
                        </td>
                    </tr>
                `;
            });

            html += `
                    </tbody>
                </table>
            `;

            tableContainer.innerHTML = html;
        }

        function getBadgeClass(source) {
            const badges = {
                'customer': 'badge-customer',
                'admin': 'badge-admin',
                'system': 'badge-system'
            };
            return badges[source] || 'badge-customer';
        }

        function getStatusBadge(status) {
            const badges = {
                'Pending': 'badge-pending',
                'Approved': 'badge-approved',
                'Refunded': 'badge-refunded',
                'Rejected': 'badge-rejected'
            };
            return badges[status] || 'badge-pending';
        }

        function formatSource(source) {
            const formats = {
                'customer': 'Customer',
                'admin': 'Admin',
                'system': 'System (Auto)'
            };
            return formats[source] || source;
        }

        function formatCategory(category) {
            return category ? category.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase()) : 'N/A';
        }

        function formatDate(dateString) {
            if (!dateString) return 'N/A';
            const date = new Date(dateString);
            return date.toLocaleString('en-IN', { 
                year: 'numeric', 
                month: 'short', 
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            });
        }

        function switchTab(tab) {
            currentTab = tab;
            document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
            document.querySelector(`[data-tab="${tab}"]`).classList.add('active');
            renderCancellations();
        }

        function filterBySource(source) {
            document.getElementById('source-filter').value = source;
            loadCancellations();
        }

        function filterByStatus(status) {
            document.getElementById('status-filter').value = status;
            loadCancellations();
        }

        function resetFilters() {
            document.getElementById('search-input').value = '';
            document.getElementById('source-filter').value = '';
            document.getElementById('status-filter').value = '';
            document.getElementById('category-filter').value = '';
            document.getElementById('date-from').value = '';
            document.getElementById('date-to').value = '';
            loadCancellations();
        }

        function viewCancellationDetails(cancellation) {
            const content = `
                <div class="info-row">
                    <label>Order Number:</label>
                    <span><strong>${cancellation.order_number}</strong></span>
                </div>
                <div class="info-row">
                    <label>Customer Name:</label>
                    <span>${cancellation.customer_name}</span>
                </div>
                <div class="info-row">
                    <label>Customer Phone:</label>
                    <span>${cancellation.customer_phone}</span>
                </div>
                <div class="info-row">
                    <label>Cancelled By:</label>
                    <span><span class="badge ${getBadgeClass(cancellation.cancelled_by)}">${formatSource(cancellation.cancelled_by)}</span></span>
                </div>
                <div class="info-row">
                    <label>Status:</label>
                    <span><span class="badge ${getStatusBadge(cancellation.status)}">${cancellation.status}</span></span>
                </div>
                <div class="info-row">
                    <label>Reason Category:</label>
                    <span>${formatCategory(cancellation.reason_category)}</span>
                </div>
                <div class="info-row">
                    <label>Detailed Reason:</label>
                    <span>${cancellation.reason || 'N/A'}</span>
                </div>
                <div class="info-row">
                    <label>Refund Amount:</label>
                    <span><strong>₹${parseFloat(cancellation.refund_amount || 0).toFixed(2)}</strong></span>
                </div>
                <div class="info-row">
                    <label>Refund Status:</label>
                    <span>${cancellation.refund_status || 'N/A'}</span>
                </div>
                <div class="info-row">
                    <label>Cancelled At:</label>
                    <span>${formatDate(cancellation.cancelled_at)}</span>
                </div>
                ${cancellation.approved_at ? `
                <div class="info-row">
                    <label>Approved At:</label>
                    <span>${formatDate(cancellation.approved_at)}</span>
                </div>
                ` : ''}
                ${cancellation.admin_notes ? `
                <div class="info-row">
                    <label>Admin Notes:</label>
                    <span>${cancellation.admin_notes}</span>
                </div>
                ` : ''}
            `;

            document.getElementById('details-content').innerHTML = content;
            document.getElementById('detailsModal').classList.add('active');
        }

        function openProcessModal(cancellation) {
            document.getElementById('process-cancellation-id').value = cancellation.id;
            document.getElementById('process-order-number').value = cancellation.order_number;
            document.getElementById('process-customer-name').value = cancellation.customer_name;
            document.getElementById('process-refund-amount').value = cancellation.refund_amount || 0;
            document.getElementById('processModal').classList.add('active');
        }

        async function processCancellation(e) {
            e.preventDefault();

            const cancellationId = document.getElementById('process-cancellation-id').value;
            const decision = document.getElementById('process-decision').value;
            const refundAmount = document.getElementById('process-refund-amount').value;
            const notes = document.getElementById('process-notes').value;

            if (!decision) {
                showAlert('Please select an action', 'error');
                return;
            }

            try {
                const formData = new FormData();
                formData.append('cancellation_id', cancellationId);
                formData.append('action', decision);
                formData.append('refund_amount', refundAmount);
                formData.append('notes', notes);

                const response = await fetch('process_cancellation.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (data.success) {
                    showAlert(data.message, 'success');
                    closeModal('processModal');
                    loadCancellations();
                } else {
                    showAlert(data.message, 'error');
                }
            } catch (error) {
                showAlert('Error processing cancellation: ' + error.message, 'error');
            }
        }

        async function cancelOrder(e) {
            e.preventDefault();

            const orderId = document.getElementById('cancel-order-id').value;
            const reasonCategory = document.getElementById('cancel-reason-category').value;
            const reason = document.getElementById('cancel-reason').value;
            const initiateRefund = document.getElementById('cancel-initiate-refund').value;

            try {
                const formData = new FormData();
                formData.append('order_id', orderId);
                formData.append('reason_category', reasonCategory);
                formData.append('reason', reason);
                formData.append('cancelled_by', 'admin');
                formData.append('initiate_refund', initiateRefund);

                const response = await fetch('cancel_order.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (data.success) {
                    showAlert(data.message, 'success');
                    closeModal('cancelModal');
                    document.getElementById('cancel-form').reset();
                    loadCancellations();
                } else {
                    showAlert(data.message, 'error');
                }
            } catch (error) {
                showAlert('Error cancelling order: ' + error.message, 'error');
            }
        }

        function exportCancellations() {
            window.location.href = 'export_cancellations.php?' + new URLSearchParams({
                source: document.getElementById('source-filter').value,
                status: document.getElementById('status-filter').value,
                category: document.getElementById('category-filter').value,
                date_from: document.getElementById('date-from').value,
                date_to: document.getElementById('date-to').value
            });
        }

        function closeModal(modalId) {
            document.getElementById(modalId).classList.remove('active');
        }

        function showAlert(message, type) {
            const alertContainer = document.getElementById('alert-container');
            const alertClass = type === 'success' ? 'alert-success' : 'alert-error';
            
            alertContainer.innerHTML = `
                <div class="alert ${alertClass}">
                    ${message}
                </div>
            `;

            setTimeout(() => {
                alertContainer.innerHTML = '';
            }, 5000);
        }

        // Close modals when clicking outside
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.classList.remove('active');
            }
        }
    </script>
</body>
</html>
