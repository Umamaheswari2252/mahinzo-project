<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bulk Operations Panel - Mahinzo</title>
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

        .content-box {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 20px;
        }

        .operations-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .operation-card {
            background: white;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            padding: 25px;
            transition: all 0.3s;
            cursor: pointer;
        }

        .operation-card:hover {
            border-color: #667eea;
            box-shadow: 0 4px 12px rgba(102, 126, 234, 0.2);
        }

        .operation-card h3 {
            font-size: 20px;
            color: #111827;
            margin-bottom: 10px;
        }

        .operation-card p {
            font-size: 14px;
            color: #6b7280;
            margin-bottom: 15px;
        }

        .operation-card .icon {
            font-size: 36px;
            margin-bottom: 15px;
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

        .btn-success {
            background: #10b981;
            color: white;
        }

        .btn-danger {
            background: #ef4444;
            color: white;
        }

        .btn:hover {
            opacity: 0.9;
            transform: translateY(-1px);
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th {
            background: #f9fafb;
            padding: 12px;
            text-align: left;
            font-weight: 600;
            color: #374151;
            border-bottom: 2px solid #e5e7eb;
        }

        td {
            padding: 12px;
            border-bottom: 1px solid #e5e7eb;
        }

        .checkbox-cell {
            width: 40px;
        }

        .select-all-row {
            background: #fef3c7;
        }

        .selected-count {
            background: #667eea;
            color: white;
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: none;
        }

        .selected-count.show {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .bulk-actions {
            display: flex;
            gap: 10px;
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
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #e5e7eb;
        }

        .close-modal {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: #9ca3af;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 500;
            color: #555;
            margin-bottom: 5px;
        }

        .form-group select {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 14px;
            font-family: 'Times New Roman', Times, serif;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <div>
                <h1>📦 Bulk Operations Panel</h1>
                <p>Perform mass actions on multiple orders - Save time with bulk processing</p>
            </div>
            <a href="dashboard.php" class="back-btn">← Back to Dashboard</a>
        </div>
    </div>

    <div class="container">
        <!-- Quick Actions -->
        <div class="operations-grid">
            <div class="operation-card" onclick="openBulkModal('status')">
                <div class="icon">🔄</div>
                <h3>Bulk Status Update</h3>
                <p>Update status for multiple orders at once</p>
            </div>

            <div class="operation-card" onclick="openBulkModal('assign')">
                <div class="icon">👷</div>
                <h3>Bulk Assign Delivery</h3>
                <p>Assign multiple orders to delivery staff</p>
            </div>

            <div class="operation-card" onclick="bulkPrintInvoices()">
                <div class="icon">🖨️</div>
                <h3>Bulk Print Invoices</h3>
                <p>Download invoices for selected orders</p>
            </div>

            <div class="operation-card" onclick="bulkExport()">
                <div class="icon">📥</div>
                <h3>Bulk Export CSV</h3>
                <p>Export selected orders to Excel/CSV</p>
            </div>

            <div class="operation-card" onclick="openBulkModal('sms')">
                <div class="icon">📱</div>
                <h3>Bulk Send SMS</h3>
                <p>Send SMS notifications to customers</p>
            </div>

            <div class="operation-card" onclick="openBulkModal('email')">
                <div class="icon">📧</div>
                <h3>Bulk Send Email</h3>
                <p>Send emails to multiple customers</p>
            </div>
        </div>

        <!-- Filters -->
        <div class="content-box">
            <h3 style="margin-bottom: 15px;">Select Orders for Bulk Action</h3>
            <div class="filters-section">
                <div class="filter-group">
                    <label>Order Status</label>
                    <select id="status-filter">
                        <option value="">All Status</option>
                        <option value="pending">Pending</option>
                        <option value="confirmed">Confirmed</option>
                        <option value="processing">Processing</option>
                        <option value="shipped">Shipped</option>
                        <option value="delivered">Delivered</option>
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
            <button class="btn btn-primary" onclick="loadOrders()">🔍 Load Orders</button>
        </div>

        <!-- Selected Count -->
        <div class="selected-count" id="selected-count">
            <div>
                <strong><span id="count">0</span></strong> orders selected
            </div>
            <div class="bulk-actions">
                <button class="btn btn-success" onclick="openBulkModal('status')">Update Status</button>
                <button class="btn btn-danger" onclick="clearSelection()">Clear Selection</button>
            </div>
        </div>

        <!-- Orders Table -->
        <div class="content-box">
            <table id="orders-table">
                <thead>
                    <tr>
                        <th class="checkbox-cell">
                            <input type="checkbox" id="select-all" onchange="toggleSelectAll()">
                        </th>
                        <th>Order #</th>
                        <th>Customer</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody id="orders-tbody">
                    <tr>
                        <td colspan="6" style="text-align: center; padding: 40px; color: #9ca3af;">
                            Click "Load Orders" to begin
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Bulk Action Modal -->
    <div id="bulk-modal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="modal-title">Bulk Action</h2>
                <button class="close-modal" onclick="closeModal()">×</button>
            </div>
            <div id="modal-body"></div>
        </div>
    </div>

    <script>
        let selectedOrders = new Set();
        let allOrders = [];

        async function loadOrders() {
            const status = document.getElementById('status-filter').value;
            const dateFrom = document.getElementById('date-from').value;
            const dateTo = document.getElementById('date-to').value;

            try {
                const url = `fetch_orders_bulk.php?status=${status}&date_from=${dateFrom}&date_to=${dateTo}`;
                const response = await fetch(url);
                const data = await response.json();

                if (data.success) {
                    allOrders = data.orders;
                    renderOrdersTable();
                }
            } catch (error) {
                console.error('Error loading orders:', error);
            }
        }

        function renderOrdersTable() {
            const tbody = document.getElementById('orders-tbody');
            
            if (allOrders.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" style="text-align: center; padding: 40px; color: #9ca3af;">No orders found</td></tr>';
                return;
            }

            tbody.innerHTML = allOrders.map(order => `
                <tr>
                    <td class="checkbox-cell">
                        <input type="checkbox" class="order-checkbox" value="${order.id}" onchange="updateSelection()">
                    </td>
                    <td>${order.order_number}</td>
                    <td>${order.customer_name}</td>
                    <td>₹${parseFloat(order.total_amount).toLocaleString('en-IN')}</td>
                    <td>${order.order_status}</td>
                    <td>${formatDate(order.created_at)}</td>
                </tr>
            `).join('');
        }

        function toggleSelectAll() {
            const checked = document.getElementById('select-all').checked;
            document.querySelectorAll('.order-checkbox').forEach(cb => {
                cb.checked = checked;
            });
            updateSelection();
        }

        function updateSelection() {
            selectedOrders.clear();
            document.querySelectorAll('.order-checkbox:checked').forEach(cb => {
                selectedOrders.add(parseInt(cb.value));
            });

            const countDiv = document.getElementById('selected-count');
            document.getElementById('count').textContent = selectedOrders.size;
            
            if (selectedOrders.size > 0) {
                countDiv.classList.add('show');
            } else {
                countDiv.classList.remove('show');
            }
        }

        function clearSelection() {
            selectedOrders.clear();
            document.querySelectorAll('.order-checkbox').forEach(cb => cb.checked = false);
            document.getElementById('select-all').checked = false;
            updateSelection();
        }

        function openBulkModal(action) {
            if (selectedOrders.size === 0) {
                alert('Please select at least one order');
                return;
            }

            const modal = document.getElementById('bulk-modal');
            const title = document.getElementById('modal-title');
            const body = document.getElementById('modal-body');

            if (action === 'status') {
                title.textContent = 'Bulk Status Update';
                body.innerHTML = `
                    <div class="form-group">
                        <label>Select New Status</label>
                        <select id="bulk-status">
                            <option value="confirmed">Confirmed</option>
                            <option value="processing">Processing</option>
                            <option value="shipped">Shipped</option>
                            <option value="delivered">Delivered</option>
                            <option value="cancelled">Cancelled</option>
                        </select>
                    </div>
                    <button class="btn btn-primary" onclick="executeBulkStatus()">Update ${selectedOrders.size} Orders</button>
                `;
            } else if (action === 'assign') {
                title.textContent = 'Bulk Assign Delivery Staff';
                body.innerHTML = `
                    <div class="form-group">
                        <label>Select Delivery Staff</label>
                        <select id="bulk-staff">
                            <option value="">Loading staff...</option>
                        </select>
                    </div>
                    <button class="btn btn-primary" onclick="executeBulkAssign()">Assign ${selectedOrders.size} Orders</button>
                `;
                loadDeliveryStaff();
            }

            modal.classList.add('active');
        }

        function closeModal() {
            document.getElementById('bulk-modal').classList.remove('active');
        }

        async function executeBulkStatus() {
            const status = document.getElementById('bulk-status').value;
            
            try {
                const formData = new FormData();
                formData.append('order_ids', JSON.stringify(Array.from(selectedOrders)));
                formData.append('status', status);

                const response = await fetch('bulk_update_status.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();
                
                if (data.success) {
                    alert(`Successfully updated ${data.updated_count} orders`);
                    closeModal();
                    clearSelection();
                    loadOrders();
                } else {
                    alert('Error: ' + data.message);
                }
            } catch (error) {
                alert('Error updating orders');
            }
        }

        function bulkPrintInvoices() {
            if (selectedOrders.size === 0) {
                alert('Please select orders first');
                return;
            }
            alert('Invoice printing feature - Coming soon!');
        }

        function bulkExport() {
            if (selectedOrders.size === 0) {
                alert('Please select orders first');
                return;
            }
            const ids = Array.from(selectedOrders).join(',');
            window.open(`bulk_export.php?order_ids=${ids}`, '_blank');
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
