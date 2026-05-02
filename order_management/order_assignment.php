<?php
require_once '../db.php';

$returnModule = trim((string) ($_GET['return_module'] ?? ''));
$backHref = $returnModule === 'delivery_management' ? '../delivery_management/index.php' : 'dashboard.php';
$backLabel = $returnModule === 'delivery_management' ? 'Back to Delivery Dashboard' : 'Back to Dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Assignment & Staff Management - Mahinzo</title>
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

        .stat-card.unassigned { border-left-color: #ef4444; }
        .stat-card.assigned { border-left-color: #667eea; }
        .stat-card.accepted { border-left-color: #10b981; }
        .stat-card.rejected { border-left-color: #f59e0b; }
        .stat-card.staff { border-left-color: #764ba2; }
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

        .page-title {
            font-size: 20px;
            font-weight: 600;
            margin-bottom: 20px;
            color: #111827;
            display: flex;
            align-items: center;
            justify-content: space-between;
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

        .two-column-layout {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        @media (max-width: 1024px) {
            .two-column-layout {
                grid-template-columns: 1fr;
            }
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

        .badge-unassigned { background: #fee2e2; color: #991b1b; }
        .badge-assigned { background: #dbeafe; color: #1e40af; }
        .badge-accepted { background: #d1fae5; color: #065f46; }
        .badge-rejected { background: #fef3c7; color: #92400e; }
        .badge-completed { background: #e0e7ff; color: #3730a3; }

        .badge-active { background: #d1fae5; color: #065f46; }
        .badge-inactive { background: #f3f4f6; color: #6b7280; }
        .badge-busy { background: #fef3c7; color: #92400e; }

        .action-btn {
            padding: 6px 12px;
            font-size: 12px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            margin-right: 5px;
            transition: all 0.2s;
        }

        .action-btn-assign {
            background: #667eea;
            color: white;
        }

        .action-btn-assign:hover {
            background: #5567d8;
        }

        .action-btn-reassign {
            background: #f59e0b;
            color: white;
        }

        .action-btn-reassign:hover {
            background: #d97706;
        }

        .action-btn-view {
            background: #6b7280;
            color: white;
        }

        .action-btn-view:hover {
            background: #4b5563;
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
            min-height: 80px;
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

        .staff-card {
            background: #f9fafb;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 10px;
            cursor: pointer;
            transition: all 0.3s;
            border: 2px solid transparent;
        }

        .staff-card:hover {
            background: #f3f4f6;
            border-color: #667eea;
        }

        .staff-card.selected {
            background: #ede9fe;
            border-color: #667eea;
        }

        .staff-card h4 {
            font-size: 16px;
            margin-bottom: 5px;
        }

        .staff-card p {
            font-size: 13px;
            color: #6b7280;
            margin: 3px 0;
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
            content: '...';
            animation: loading 1.2s infinite;
            font-size: 20px;
        }

        @keyframes loading {
            0%, 100% { opacity: 0.2; }
            50% { opacity: 1; }
        }

        .workload-bar {
            width: 100%;
            height: 8px;
            background: #e5e7eb;
            border-radius: 4px;
            overflow: hidden;
            margin-top: 5px;
        }

        .workload-fill {
            height: 100%;
            background: linear-gradient(90deg, #10b981 0%, #ef4444 100%);
            transition: width 0.3s;
        }
    </style>
</head>
<body>
    <div class="header">
        <div style="display: flex; justify-content: space-between; align-items: center;">
            <div>
                <h1>Order Assignment & Staff Management</h1>
                <p>Assign delivery orders to staff, track workload & performance</p>
            </div>
            <a href="<?= htmlspecialchars($backHref) ?>" style="background: rgba(255,255,255,0.2); color: white; padding: 12px 24px; border-radius: 8px; text-decoration: none; font-weight: 600; transition: all 0.3s;" onmouseover="this.style.background='rgba(255,255,255,0.3)'" onmouseout="this.style.background='rgba(255,255,255,0.2)'">
                &larr; <?= htmlspecialchars($backLabel) ?>
            </a>
        </div>
    </div>

    <div class="container">
        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card unassigned" onclick="filterByStatus('unassigned')">
                <h3 id="unassigned-count">0</h3>
                <p>Unassigned Orders</p>
            </div>
            <div class="stat-card assigned" onclick="filterByStatus('assigned')">
                <h3 id="assigned-count">0</h3>
                <p>Assigned Orders</p>
            </div>
            <div class="stat-card accepted" onclick="filterByStatus('accepted')">
                <h3 id="accepted-count">0</h3>
                <p>Accepted by Staff</p>
            </div>
            <div class="stat-card rejected" onclick="filterByStatus('rejected')">
                <h3 id="rejected-count">0</h3>
                <p>Rejected by Staff</p>
            </div>
            <div class="stat-card staff">
                <h3 id="active-staff-count">0</h3>
                <p>Active Staff</p>
            </div>
            <div class="stat-card total">
                <h3 id="total-assignments">0</h3>
                <p>Total Assignments</p>
            </div>
        </div>

        <div class="two-column-layout">
            <!-- Left Column: Unassigned Orders -->
            <div>
                <div class="content-box">
                    <div class="page-title">
                        Unassigned Orders
                        <button class="btn btn-primary" onclick="bulkAssignOrders()">
                            Bulk Assign
                        </button>
                    </div>

                    <div class="filters-section">
                        <div class="filter-group">
                            <label>Search Order</label>
                            <input type="text" id="order-search" placeholder="Order ID, Customer, Phone...">
                        </div>
                    </div>

                    <div id="orders-container">
                        <div class="loading">Loading orders</div>
                    </div>
                </div>
            </div>

            <!-- Right Column: Delivery Staff -->
            <div>
                <div class="content-box">
                    <div class="page-title">
                        Delivery Staff
                        <button class="btn btn-success" onclick="refreshStaffList()">
                            Refresh
                        </button>
                    </div>

                    <div class="filters-section">
                        <div class="filter-group">
                            <label>Staff Status</label>
                            <select id="staff-status-filter" onchange="loadStaff()">
                                <option value="">All Staff</option>
                                <option value="active">Active</option>
                                <option value="inactive">Inactive</option>
                                <option value="busy">Busy</option>
                            </select>
                        </div>
                    </div>

                    <div id="staff-container">
                        <div class="loading">Loading staff</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Assignment History -->
        <div class="content-box">
            <div class="page-title">
                Assignment History
                <button class="btn btn-success" onclick="exportAssignments()">
                    Export CSV
                </button>
            </div>

            <div class="tabs">
                <button class="tab active" data-tab="all" onclick="switchTab('all')">All Assignments</button>
                <button class="tab" data-tab="assigned" onclick="switchTab('assigned')">Assigned</button>
                <button class="tab" data-tab="accepted" onclick="switchTab('accepted')">Accepted</button>
                <button class="tab" data-tab="rejected" onclick="switchTab('rejected')">Rejected</button>
            </div>

            <div id="alert-container"></div>
            <div id="assignments-table-container">
                <div class="loading">Loading assignments</div>
            </div>
        </div>
    </div>

    <!-- Assign Order Modal -->
    <div id="assignModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Assign Order to Staff</h2>
                <button class="close-modal" onclick="closeModal('assignModal')">&times;</button>
            </div>
            <form id="assign-form">
                <input type="hidden" id="assign-order-id">
                
                <div class="form-group">
                    <label>Order ID</label>
                    <input type="text" id="assign-order-number" readonly>
                </div>

                <div class="form-group">
                    <label>Customer</label>
                    <input type="text" id="assign-customer-name" readonly>
                </div>

                <div class="form-group">
                    <label>Delivery Address</label>
                    <textarea id="assign-delivery-address" readonly></textarea>
                </div>

                <div class="form-group">
                    <label>Select Delivery Staff *</label>
                    <div id="staff-list">
                        <!-- Staff cards will be loaded here -->
                    </div>
                </div>

                <div class="form-group">
                    <label>Assignment Notes</label>
                    <textarea id="assign-notes" placeholder="Any special instructions..."></textarea>
                </div>

                <div class="action-buttons">
                    <button type="submit" class="btn btn-primary">Assign Order</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('assignModal')">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Reassign Order Modal -->
    <div id="reassignModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Reassign Order</h2>
                <button class="close-modal" onclick="closeModal('reassignModal')">&times;</button>
            </div>
            <form id="reassign-form">
                <input type="hidden" id="reassign-assignment-id">
                
                <div class="form-group">
                    <label>Order ID</label>
                    <input type="text" id="reassign-order-number" readonly>
                </div>

                <div class="form-group">
                    <label>Current Staff</label>
                    <input type="text" id="reassign-current-staff" readonly>
                </div>

                <div class="form-group">
                    <label>Select New Staff *</label>
                    <div id="reassign-staff-list">
                        <!-- Staff cards will be loaded here -->
                    </div>
                </div>

                <div class="form-group">
                    <label>Reassignment Reason *</label>
                    <textarea id="reassign-reason" required placeholder="Why are you reassigning this order..."></textarea>
                </div>

                <div class="action-buttons">
                    <button type="submit" class="btn btn-primary">Reassign Order</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('reassignModal')">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        let allOrders = [];
        let allStaff = [];
        let allAssignments = [];
        let selectedStaffId = null;
        let currentTab = 'all';

        document.addEventListener('DOMContentLoaded', function() {
            loadOrders();
            loadStaff();
            loadAssignments();

            // Form handlers
            document.getElementById('assign-form').addEventListener('submit', assignOrder);
            document.getElementById('reassign-form').addEventListener('submit', reassignOrder);

            // Search filter
            document.getElementById('order-search').addEventListener('keyup', renderOrders);
        });

        async function loadOrders() {
            try {
                const response = await fetch('fetch_unassigned_orders.php');
                const data = await response.json();

                if (!data.success) {
                    throw new Error(data.message || 'Failed to load orders');
                }

                allOrders = data.orders;
                renderOrders();
            } catch (error) {
                document.getElementById('orders-container').innerHTML = `
                    <div class="empty-state">
                        <h3>Error Loading Orders</h3>
                        <p>${error.message}</p>
                    </div>
                `;
            }
        }

        function renderOrders() {
            const container = document.getElementById('orders-container');
            const search = document.getElementById('order-search').value.toLowerCase();

            let filtered = allOrders.filter(order => {
                if (search && !order.id.toString().toLowerCase().includes(search) &&
                    !order.customer_name.toLowerCase().includes(search) &&
                    !order.customer_phone.toLowerCase().includes(search)) {
                    return false;
                }

                return true;
            });

            if (filtered.length === 0) {
                container.innerHTML = `
                    <div class="empty-state">
                        <h3>No Unassigned Orders</h3>
                        <p>All orders have been assigned to delivery staff</p>
                    </div>
                `;
                return;
            }

            let html = `<table>
                <thead>
                    <tr>
                        <th><input type="checkbox" id="select-all" onclick="toggleSelectAll()"></th>
                        <th>Order ID</th>
                        <th>Customer</th>
                        <th>Address</th>
                        <th>Amount</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>`;

            filtered.forEach(order => {
                html += `
                    <tr>
                        <td><input type="checkbox" class="order-checkbox" value="${order.id}"></td>
                        <td><strong>#${order.id}</strong></td>
                        <td>${order.customer_name}<br><small>${order.customer_phone}</small></td>
                        <td><small>${order.address || 'N/A'}</small></td>
                        <td><strong>â‚¹${parseFloat(order.total_amount).toFixed(2)}</strong></td>
                        <td>
                            <button class="action-btn action-btn-assign" onclick='openAssignModal(${JSON.stringify(order)})'>
                                Assign
                            </button>
                        </td>
                    </tr>
                `;
            });

            html += `</tbody></table>`;
            container.innerHTML = html;
        }

        async function loadStaff() {
            try {
                const statusFilter = document.getElementById('staff-status-filter').value;
                const response = await fetch('fetch_delivery_staff.php?status=' + statusFilter);
                const data = await response.json();

                if (!data.success) {
                    throw new Error(data.message || 'Failed to load staff');
                }

                allStaff = data.staff;
                document.getElementById('active-staff-count').textContent = data.active_count || 0;
                renderStaff();
            } catch (error) {
                document.getElementById('staff-container').innerHTML = `
                    <div class="empty-state">
                        <h3>Error Loading Staff</h3>
                        <p>${error.message}</p>
                    </div>
                `;
            }
        }

        function renderStaff() {
            const container = document.getElementById('staff-container');

            if (allStaff.length === 0) {
                container.innerHTML = `
                    <div class="empty-state">
                        <h3>No Staff Available</h3>
                        <p>Add delivery staff to assign orders</p>
                    </div>
                `;
                return;
            }

            let html = '';
            allStaff.forEach(staff => {
                const statusLower = (staff.status || '').toLowerCase();
                const statusBadge = ['active', 'on delivery'].includes(statusLower) ? 'badge-active' : 
                                   statusLower === 'busy' ? 'badge-busy' : 'badge-inactive';
                                   
                const workloadPercent = Math.min((staff.current_orders / 10) * 100, 100);

                html += `
                    <div class="staff-card">
                        <h4>${staff.full_name || staff.name} <span class="badge ${statusBadge}">${staff.status}</span></h4>
                        <p>Phone: ${staff.phone_primary || staff.phone || 'N/A'}</p>
                        <p>Zone: ${staff.zone || staff.assigned_zone || 'All Zones'}</p>
                        <p>Current Orders: ${staff.current_orders || 0} / 10</p>
                        <div class="workload-bar">
                            <div class="workload-fill" style="width: ${workloadPercent}%"></div>
                        </div>
                    </div>
                `;
            });

            container.innerHTML = html;
        }

        async function loadAssignments() {
            try {
                const response = await fetch('fetch_assignments.php');
                const data = await response.json();

                if (!data.success) {
                    throw new Error(data.message || 'Failed to load assignments');
                }

                allAssignments = data.assignments;
                updateAssignmentStats(data.stats);
                renderAssignments();
            } catch (error) {
                document.getElementById('assignments-table-container').innerHTML = `
                    <div class="empty-state">
                        <h3>Error Loading Assignments</h3>
                        <p>${error.message}</p>
                    </div>
                `;
            }
        }

        function updateAssignmentStats(stats) {
            document.getElementById('unassigned-count').textContent = stats.unassigned_count || 0;
            document.getElementById('assigned-count').textContent = stats.assigned_count || 0;
            document.getElementById('accepted-count').textContent = stats.accepted_count || 0;
            document.getElementById('rejected-count').textContent = stats.rejected_count || 0;
            document.getElementById('total-assignments').textContent = stats.total_count || 0;
        }

        function renderAssignments() {
            const container = document.getElementById('assignments-table-container');
            
            let filtered = allAssignments.filter(assignment => {
                if (currentTab === 'all') return true;
                return assignment.status.toLowerCase() === currentTab;
            });

            if (filtered.length === 0) {
                container.innerHTML = `
                    <div class="empty-state">
                        <h3>No Assignments Found</h3>
                        <p>No assignment records match your criteria</p>
                    </div>
                `;
                return;
            }

            let html = `<table>
                <thead>
                    <tr>
                        <th>Order #</th>
                        <th>Customer</th>
                        <th>Assigned To</th>
                        <th>Status</th>
                        <th>Assigned Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>`;

            filtered.forEach(assignment => {
                const statusBadge = getAssignmentBadge(assignment.status);
                
                html += `
                    <tr>
                        <td><strong>#${assignment.order_id}</strong></td>
                        <td>${assignment.customer_name}<br><small>${assignment.customer_phone}</small></td>
                        <td>${assignment.staff_name || 'N/A'}<br><small>${assignment.staff_phone || ''}</small></td>
                        <td><span class="badge ${statusBadge}">${assignment.status}</span></td>
                        <td>${formatDate(assignment.assigned_at)}</td>
                        <td>
                            ${['Assigned', 'Accepted', 'Rejected'].includes(assignment.status) ? `
                                <button class="action-btn action-btn-reassign" onclick='openReassignModal(${JSON.stringify(assignment)})'>
                                    Reassign
                                </button>
                            ` : ''}
                        </td>
                    </tr>
                `;
            });

            html += `</tbody></table>`;
            container.innerHTML = html;
        }

        function getAssignmentBadge(status) {
            const badges = {
                'Unassigned': 'badge-unassigned',
                'Assigned': 'badge-assigned',
                'Accepted': 'badge-accepted',
                'Rejected': 'badge-rejected',
                'Completed': 'badge-completed'
            };
            return badges[status] || 'badge-assigned';
        }

        function openAssignModal(order) {
            document.getElementById('assign-order-id').value = order.id;
            document.getElementById('assign-order-number').value = '#' + order.id;
            document.getElementById('assign-customer-name').value = order.customer_name;
            document.getElementById('assign-delivery-address').value = order.address || 'N/A';

            // Load staff selection
            loadStaffSelection('staff-list');
            
            document.getElementById('assignModal').classList.add('active');
        }

        function openReassignModal(assignment) {
            document.getElementById('reassign-assignment-id').value = assignment.id;
            document.getElementById('reassign-order-number').value = '#' + assignment.order_id;
            document.getElementById('reassign-current-staff').value = assignment.staff_name || 'N/A';

            // Load staff selection
            loadStaffSelection('reassign-staff-list');
            
            document.getElementById('reassignModal').classList.add('active');
        }

        function loadStaffSelection(containerId) {
            const container = document.getElementById(containerId);
            let html = '';

            allStaff.filter(s => ['active', 'on delivery'].includes((s.status || '').toLowerCase())).forEach(staff => {
                const workloadPercent = Math.min((staff.current_orders / 10) * 100, 100);
                
                html += `
                    <div class="staff-card" onclick="selectStaff(${staff.id}, '${containerId}', this)">
                        <h4>${staff.full_name || staff.name} <span class="badge badge-active">${staff.status}</span></h4>
                        <p>Phone: ${staff.phone_primary || staff.phone || 'N/A'}</p>
                        <p>Zone: ${staff.zone || staff.assigned_zone || 'All Zones'}</p>
                        <p>Current Orders: ${staff.current_orders || 0} / 10</p>
                        <div class="workload-bar">
                            <div class="workload-fill" style="width: ${workloadPercent}%"></div>
                        </div>
                    </div>
                `;
            });

            container.innerHTML = html || '<p>No active staff available</p>';
        }

        function selectStaff(staffId, containerId, element) {
            selectedStaffId = staffId;
            
            // Visual feedback
            const cards = document.querySelectorAll(`#${containerId} .staff-card`);
            cards.forEach(card => card.classList.remove('selected'));
            if (element) {
                element.classList.add('selected');
            }
        }

        async function assignOrder(e) {
            e.preventDefault();

            if (!selectedStaffId) {
                showAlert('Please select a delivery staff', 'error');
                return;
            }

            const orderId = document.getElementById('assign-order-id').value;
            const notes = document.getElementById('assign-notes').value;

            try {
                const formData = new FormData();
                formData.append('order_id', orderId);
                formData.append('staff_id', selectedStaffId);
                formData.append('notes', notes);

                const response = await fetch('assign_order.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (data.success) {
                    showAlert(data.message, 'success');
                    closeModal('assignModal');
                    selectedStaffId = null;
                    loadOrders();
                    loadStaff();
                    loadAssignments();
                } else {
                    showAlert(data.message, 'error');
                }
            } catch (error) {
                showAlert('Error assigning order: ' + error.message, 'error');
            }
        }

        async function reassignOrder(e) {
            e.preventDefault();

            if (!selectedStaffId) {
                showAlert('Please select a new delivery staff', 'error');
                return;
            }

            const assignmentId = document.getElementById('reassign-assignment-id').value;
            const reason = document.getElementById('reassign-reason').value;

            try {
                const formData = new FormData();
                formData.append('assignment_id', assignmentId);
                formData.append('new_staff_id', selectedStaffId);
                formData.append('reason', reason);

                const response = await fetch('reassign_order.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (data.success) {
                    showAlert(data.message, 'success');
                    closeModal('reassignModal');
                    selectedStaffId = null;
                    loadOrders();
                    loadStaff();
                    loadAssignments();
                } else {
                    showAlert(data.message, 'error');
                }
            } catch (error) {
                showAlert('Error reassigning order: ' + error.message, 'error');
            }
        }

        function switchTab(tab) {
            currentTab = tab;
            document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
            document.querySelector(`[data-tab="${tab}"]`).classList.add('active');
            renderAssignments();
        }

        function filterByStatus(status) {
            currentTab = status;
            document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
            document.querySelector(`[data-tab="${status}"]`)?.classList.add('active');
            renderAssignments();
        }

        function refreshStaffList() {
            loadStaff();
        }

        function toggleSelectAll() {
            const checkboxes = document.querySelectorAll('.order-checkbox');
            const selectAll = document.getElementById('select-all').checked;
            checkboxes.forEach(cb => cb.checked = selectAll);
        }

        function bulkAssignOrders() {
            const selected = Array.from(document.querySelectorAll('.order-checkbox:checked')).map(cb => cb.value);
            
            if (selected.length === 0) {
                showAlert('Please select orders to assign', 'error');
                return;
            }

            showAlert(`Bulk assignment for ${selected.length} orders coming soon!`, 'error');
        }

        function exportAssignments() {
            window.location.href = 'export_assignments.php';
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

        function closeModal(modalId) {
            document.getElementById(modalId).classList.remove('active');
            selectedStaffId = null;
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

        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.classList.remove('active');
                selectedStaffId = null;
            }
        }
    </script>
</body>
</html>
