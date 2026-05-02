<?php
require_once '../db.php';

$prefillSearch = trim((string) ($_GET['search'] ?? ''));
$focusOrder = null;
$focusOrderId = isset($_GET['order_id']) ? (int) $_GET['order_id'] : 0;

if ($focusOrderId > 0) {
    try {
        $orderStmt = $pdo->prepare(
            "SELECT id, order_number, created_at, customer_name, customer_phone, address
             FROM orders
             WHERE id = ?"
        );
        $orderStmt->execute([$focusOrderId]);
        $focusOrder = $orderStmt->fetch(PDO::FETCH_ASSOC);

        if ($focusOrder) {
            $focusOrder['order_number'] = mhnz_resolve_order_number(
                (int) $focusOrderId,
                $focusOrder['created_at'] ?? null,
                $focusOrder['order_number'] ?? null
            );

            $shipmentCountStmt = $pdo->prepare("SELECT COUNT(*) FROM order_shipments WHERE order_id = ?");
            $shipmentCountStmt->execute([$focusOrderId]);
            $focusOrder['has_shipment'] = ((int) $shipmentCountStmt->fetchColumn()) > 0;

            if ($prefillSearch === '') {
                $prefillSearch = (string) $focusOrderId;
            }
        }
    } catch (PDOException $e) {
        $focusOrder = null;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shipment & Tracking Management - Mahinzo</title>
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

        .stat-card.pending { border-left-color: #f59e0b; }
        .stat-card.in-transit { border-left-color: #667eea; }
        .stat-card.out-delivery { border-left-color: #8b5cf6; }
        .stat-card.delivered { border-left-color: #10b981; }
        .stat-card.failed { border-left-color: #ef4444; }
        .stat-card.returned { border-left-color: #6b7280; }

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

        .badge-pending { background: #fef3c7; color: #92400e; }
        .badge-created { background: #dbeafe; color: #1e40af; }
        .badge-picked { background: #ddd6fe; color: #5b21b6; }
        .badge-in-transit { background: #bfdbfe; color: #1e40af; }
        .badge-out-delivery { background: #c7d2fe; color: #3730a3; }
        .badge-delivered { background: #d1fae5; color: #065f46; }
        .badge-failed { background: #fee2e2; color: #991b1b; }
        .badge-returned { background: #f3f4f6; color: #374151; }

        .action-btn {
            padding: 6px 12px;
            font-size: 12px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            margin-right: 5px;
            transition: all 0.2s;
        }

        .action-btn-create {
            background: #667eea;
            color: white;
        }

        .action-btn-create:hover {
            background: #5567d8;
        }

        .action-btn-track {
            background: #8b5cf6;
            color: white;
        }

        .action-btn-track:hover {
            background: #7c3aed;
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
            max-width: 700px;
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

        .tracking-timeline {
            margin: 20px 0;
        }

        .tracking-step {
            display: flex;
            margin-bottom: 20px;
            position: relative;
        }

        .tracking-step:not(:last-child)::before {
            content: '';
            position: absolute;
            left: 12px;
            top: 30px;
            width: 2px;
            height: calc(100% - 10px);
            background: #e5e7eb;
        }

        .tracking-step.completed::before {
            background: #10b981;
        }

        .tracking-icon {
            width: 26px;
            height: 26px;
            border-radius: 50%;
            background: #e5e7eb;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 15px;
            flex-shrink: 0;
            position: relative;
            z-index: 1;
        }

        .tracking-step.completed .tracking-icon {
            background: #10b981;
            color: white;
        }

        .tracking-step.current .tracking-icon {
            background: #667eea;
            color: white;
        }

        .tracking-info {
            flex: 1;
        }

        .tracking-info h4 {
            font-size: 15px;
            margin-bottom: 4px;
            color: #111827;
        }

        .tracking-info p {
            font-size: 13px;
            color: #6b7280;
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

        .courier-logo {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 4px 10px;
            background: #f9fafb;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 500;
        }
    </style>
</head>
<body>
    <div class="header">
        <div style="display: flex; justify-content: space-between; align-items: center;">
            <div>
                <h1>📦 Shipment & Tracking Management</h1>
                <p>Create shipments, track deliveries & manage courier operations</p>
            </div>
            <a href="dashboard.php" style="background: rgba(255,255,255,0.2); color: white; padding: 12px 24px; border-radius: 8px; text-decoration: none; font-weight: 600; transition: all 0.3s;" onmouseover="this.style.background='rgba(255,255,255,0.3)'" onmouseout="this.style.background='rgba(255,255,255,0.2)'">
                ← Back to Dashboard
            </a>
        </div>
    </div>

    <div class="container">
        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card pending" onclick="filterByStatus('pending')">
                <h3 id="pending-count">0</h3>
                <p>Pending Shipments</p>
            </div>
            <div class="stat-card in-transit" onclick="filterByStatus('in-transit')">
                <h3 id="in-transit-count">0</h3>
                <p>In Transit</p>
            </div>
            <div class="stat-card out-delivery" onclick="filterByStatus('out-for-delivery')">
                <h3 id="out-delivery-count">0</h3>
                <p>Out for Delivery</p>
            </div>
            <div class="stat-card delivered" onclick="filterByStatus('delivered')">
                <h3 id="delivered-count">0</h3>
                <p>Delivered</p>
            </div>
            <div class="stat-card failed" onclick="filterByStatus('failed')">
                <h3 id="failed-count">0</h3>
                <p>Failed Deliveries</p>
            </div>
            <div class="stat-card returned">
                <h3 id="returned-count">0</h3>
                <p>RTO/Returned</p>
            </div>
        </div>

        <?php if ($focusOrder): ?>
            <div class="content-box">
                <div class="page-title">Shipment Shortcut for <?= htmlspecialchars($focusOrder['order_number']) ?></div>
                <div class="info-row">
                    <label>Customer</label>
                    <span><?= htmlspecialchars((string) ($focusOrder['customer_name'] ?? 'Customer')) ?></span>
                </div>
                <div class="info-row">
                    <label>Phone</label>
                    <span><?= htmlspecialchars((string) ($focusOrder['customer_phone'] ?? 'Not available')) ?></span>
                </div>
                <div class="info-row">
                    <label>Address</label>
                    <span><?= htmlspecialchars((string) ($focusOrder['address'] ?? 'Not available')) ?></span>
                </div>
                <div class="info-row">
                    <label>Shipment State</label>
                    <span><?= !empty($focusOrder['has_shipment']) ? 'Shipment already exists. Use the filtered table below to track or update it.' : 'No shipment exists yet. Create it directly from this page.' ?></span>
                </div>
                <?php if (empty($focusOrder['has_shipment'])): ?>
                    <div class="action-buttons">
                        <button class="btn btn-primary" onclick="openDirectCreateModal()">Create Shipment for This Order</button>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Filters Section -->
        <div class="content-box">
            <div class="filters-section">
                <div class="filter-group">
                    <label>Search</label>
                    <input type="text" id="search-input" placeholder="AWB, Order #, Order ID, Customer..." value="<?= htmlspecialchars($prefillSearch) ?>">
                </div>
                <div class="filter-group">
                    <label>Courier Partner</label>
                    <select id="courier-filter">
                        <option value="">All Couriers</option>
                        <option value="bluedart">Blue Dart</option>
                        <option value="delhivery">Delhivery</option>
                        <option value="dtdc">DTDC</option>
                        <option value="fedex">FedEx</option>
                        <option value="ekart">Ekart</option>
                        <option value="self">Self Delivery</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Shipment Status</label>
                    <select id="status-filter">
                        <option value="">All Statuses</option>
                        <option value="pending">Pending</option>
                        <option value="created">Created</option>
                        <option value="picked">Picked Up</option>
                        <option value="in-transit">In Transit</option>
                        <option value="out-for-delivery">Out for Delivery</option>
                        <option value="delivered">Delivered</option>
                        <option value="failed">Failed Delivery</option>
                        <option value="returned">RTO/Returned</option>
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
                <button class="btn btn-primary" onclick="loadShipments()">🔍 Apply Filters</button>
                <button class="btn btn-secondary" onclick="resetFilters()">↻ Reset</button>
                <button class="btn btn-success" onclick="exportShipments()">📥 Export CSV</button>
                <button class="btn btn-primary" onclick="openBulkCreateModal()">📦 Bulk Create Shipments</button>
            </div>
        </div>

        <!-- Tabs -->
        <div class="tabs">
            <button class="tab active" data-tab="all" onclick="switchTab('all')">All Shipments</button>
            <button class="tab" data-tab="pending" onclick="switchTab('pending')">Pending Creation</button>
            <button class="tab" data-tab="in-transit" onclick="switchTab('in-transit')">In Transit</button>
            <button class="tab" data-tab="delivered" onclick="switchTab('delivered')">Delivered</button>
            <button class="tab" data-tab="failed" onclick="switchTab('failed')">Failed/RTO</button>
        </div>

        <!-- Shipments Table -->
        <div class="content-box">
            <div id="alert-container"></div>
            <div id="table-container">
                <div class="loading">Loading shipments</div>
            </div>
        </div>
    </div>

    <!-- Create Shipment Modal -->
    <div id="createModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Create Shipment</h2>
                <button class="close-modal" onclick="closeModal('createModal')">&times;</button>
            </div>
            <form id="create-form">
                <input type="hidden" id="create-order-id">
                
                <div class="form-group">
                    <label>Order Number</label>
                    <input type="text" id="create-order-number" readonly>
                </div>

                <div class="form-group">
                    <label>Customer Name</label>
                    <input type="text" id="create-customer-name" readonly>
                </div>

                <div class="form-group">
                    <label>Delivery Address</label>
                    <textarea id="create-delivery-address" readonly></textarea>
                </div>

                <div class="form-group">
                    <label>Select Courier Partner *</label>
                    <select id="create-courier" required>
                        <option value="">Choose Courier</option>
                        <option value="bluedart">Blue Dart</option>
                        <option value="delhivery">Delhivery</option>
                        <option value="dtdc">DTDC</option>
                        <option value="fedex">FedEx</option>
                        <option value="ekart">Ekart</option>
                        <option value="self">Self Delivery</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Shipment Weight (kg)</label>
                    <input type="number" id="create-weight" step="0.01" min="0" placeholder="0.50">
                </div>

                <div class="form-group">
                    <label>Shipping Method</label>
                    <select id="create-method">
                        <option value="standard">Standard Delivery (3-5 days)</option>
                        <option value="express">Express Delivery (1-2 days)</option>
                        <option value="same-day">Same Day Delivery</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Pickup Date</label>
                    <input type="date" id="create-pickup-date" required>
                </div>

                <div class="form-group">
                    <label>Shipment Notes</label>
                    <textarea id="create-notes" placeholder="Any special instructions..."></textarea>
                </div>

                <div class="action-buttons">
                    <button type="submit" class="btn btn-primary">Create Shipment</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('createModal')">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Track Shipment Modal -->
    <div id="trackModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Track Shipment</h2>
                <button class="close-modal" onclick="closeModal('trackModal')">&times;</button>
            </div>
            <div id="tracking-content">
                <!-- Content will be loaded dynamically -->
            </div>
        </div>
    </div>

    <!-- Update Tracking Modal -->
    <div id="updateModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Update Tracking Status</h2>
                <button class="close-modal" onclick="closeModal('updateModal')">&times;</button>
            </div>
            <form id="update-form">
                <input type="hidden" id="update-shipment-id">
                
                <div class="form-group">
                    <label>AWB Number</label>
                    <input type="text" id="update-awb" readonly>
                </div>

                <div class="form-group">
                    <label>New Status *</label>
                    <select id="update-status" required>
                        <option value="">Select Status</option>
                        <option value="picked">Picked Up</option>
                        <option value="in-transit">In Transit</option>
                        <option value="out-for-delivery">Out for Delivery</option>
                        <option value="delivered">Delivered</option>
                        <option value="failed">Failed Delivery</option>
                        <option value="returned">RTO/Returned</option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Location/Remarks *</label>
                    <input type="text" id="update-location" required placeholder="Current location or remarks">
                </div>

                <div class="form-group" id="pod-group" style="display: none;">
                    <label>Proof of Delivery (Photo/Signature)</label>
                    <input type="file" id="update-pod" accept="image/*">
                </div>

                <div class="form-group">
                    <label>Additional Notes</label>
                    <textarea id="update-notes" placeholder="Comments or details..."></textarea>
                </div>

                <div class="action-buttons">
                    <button type="submit" class="btn btn-primary">Update Status</button>
                    <button type="button" class="btn btn-secondary" onclick="closeModal('updateModal')">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const directOrderContext = <?= json_encode($focusOrder ? [
            'order_id' => (int) $focusOrder['id'],
            'order_number' => (string) $focusOrder['order_number'],
            'customer_name' => (string) ($focusOrder['customer_name'] ?? ''),
            'delivery_address' => (string) ($focusOrder['address'] ?? ''),
        ] : null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        let allShipments = [];
        let currentTab = 'all';

        document.addEventListener('DOMContentLoaded', function() {
            loadShipments();

            // Filter listeners
            document.getElementById('search-input').addEventListener('keyup', renderShipments);
            document.getElementById('courier-filter').addEventListener('change', renderShipments);
            document.getElementById('status-filter').addEventListener('change', renderShipments);

            // Form handlers
            document.getElementById('create-form').addEventListener('submit', createShipment);
            document.getElementById('update-form').addEventListener('submit', updateTracking);

            // Show POD field when delivered
            document.getElementById('update-status').addEventListener('change', function() {
                const podGroup = document.getElementById('pod-group');
                podGroup.style.display = this.value === 'delivered' ? 'block' : 'none';
            });

            // Set default pickup date to tomorrow
            const tomorrow = new Date();
            tomorrow.setDate(tomorrow.getDate() + 1);
            document.getElementById('create-pickup-date').valueAsDate = tomorrow;
        });

        async function loadShipments() {
            const tableContainer = document.getElementById('table-container');
            tableContainer.innerHTML = '<div class="loading">Loading shipments</div>';

            try {
                const response = await fetch('fetch_shipments.php');
                const data = await response.json();

                if (!data.success) {
                    throw new Error(data.message || 'Failed to load shipments');
                }

                allShipments = data.shipments;
                updateStats(data.stats);
                renderShipments();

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
            document.getElementById('pending-count').textContent = stats.pending_count || 0;
            document.getElementById('in-transit-count').textContent = stats.in_transit_count || 0;
            document.getElementById('out-delivery-count').textContent = stats.out_delivery_count || 0;
            document.getElementById('delivered-count').textContent = stats.delivered_count || 0;
            document.getElementById('failed-count').textContent = stats.failed_count || 0;
            document.getElementById('returned-count').textContent = stats.returned_count || 0;
        }

        function renderShipments() {
            const tableContainer = document.getElementById('table-container');
            
            // Apply filters
            let filtered = allShipments.filter(shipment => {
                const searchTerm = document.getElementById('search-input').value.toLowerCase();
                const courierFilter = document.getElementById('courier-filter').value;
                const statusFilter = document.getElementById('status-filter').value;
                const dateFrom = document.getElementById('date-from').value;
                const dateTo = document.getElementById('date-to').value;

                // Tab filter
                if (currentTab !== 'all') {
                    if (currentTab === 'pending' && shipment.shipment_status !== 'Pending') return false;
                    if (currentTab === 'in-transit' && !['Created', 'Picked', 'In Transit'].includes(shipment.shipment_status)) return false;
                    if (currentTab === 'delivered' && shipment.shipment_status !== 'Delivered') return false;
                    if (currentTab === 'failed' && !['Failed', 'RTO'].includes(shipment.shipment_status)) return false;
                }

                // Search filter
                const orderIdText = String(shipment.order_id || '').toLowerCase();
                if (searchTerm && !shipment.awb_number?.toLowerCase().includes(searchTerm) &&
                    !shipment.order_number.toLowerCase().includes(searchTerm) &&
                    !orderIdText.includes(searchTerm) &&
                    !shipment.customer_name.toLowerCase().includes(searchTerm)) {
                    return false;
                }

                // Courier filter
                if (courierFilter && shipment.courier_partner !== courierFilter) return false;

                // Status filter
                if (statusFilter && shipment.shipment_status.toLowerCase() !== statusFilter) return false;

                // Date filters
                if (dateFrom && new Date(shipment.created_at) < new Date(dateFrom)) return false;
                if (dateTo && new Date(shipment.created_at) > new Date(dateTo + ' 23:59:59')) return false;

                return true;
            });

            if (filtered.length === 0) {
                tableContainer.innerHTML = `
                    <div class="empty-state">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4" />
                        </svg>
                        <h3>No Shipments Found</h3>
                        <p>Try adjusting your filters or create a new shipment</p>
                    </div>
                `;
                return;
            }

            let html = `
                <table>
                    <thead>
                        <tr>
                            <th>AWB Number</th>
                            <th>Order #</th>
                            <th>Customer</th>
                            <th>Courier</th>
                            <th>Status</th>
                            <th>Created Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
            `;

            filtered.forEach(shipment => {
                const statusBadge = getStatusBadge(shipment.shipment_status);
                const courierName = getCourierName(shipment.courier_partner);
                
                html += `
                    <tr>
                        <td>
                            <strong>${shipment.awb_number || 'Pending'}</strong><br>
                            <small style="color: #6b7280;">${shipment.tracking_id || 'N/A'}</small>
                        </td>
                        <td><strong>${shipment.order_number}</strong></td>
                        <td>
                            ${shipment.customer_name}<br>
                            <small style="color: #6b7280;">${shipment.customer_phone}</small>
                        </td>
                        <td><span class="courier-logo">${courierName}</span></td>
                        <td><span class="badge ${statusBadge}">${shipment.shipment_status}</span></td>
                        <td>${formatDate(shipment.created_at)}</td>
                        <td>
                            ${!shipment.awb_number ? `
                                <button class="action-btn action-btn-create" onclick='openCreateModal(${JSON.stringify(shipment)})'>
                                    Create
                                </button>
                            ` : ''}
                            ${shipment.awb_number ? `
                                <button class="action-btn action-btn-track" onclick='openTrackModal(${JSON.stringify(shipment)})'>
                                    Track
                                </button>
                                <button class="action-btn action-btn-view" onclick='openUpdateModal(${JSON.stringify(shipment)})'>
                                    Update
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

        function getStatusBadge(status) {
            const badges = {
                'Pending': 'badge-pending',
                'Created': 'badge-created',
                'Picked': 'badge-picked',
                'In Transit': 'badge-in-transit',
                'Out for Delivery': 'badge-out-delivery',
                'Delivered': 'badge-delivered',
                'Failed': 'badge-failed',
                'RTO': 'badge-returned'
            };
            return badges[status] || 'badge-pending';
        }

        function getCourierName(courier) {
            const names = {
                'bluedart': 'Blue Dart',
                'delhivery': 'Delhivery',
                'dtdc': 'DTDC',
                'fedex': 'FedEx',
                'ekart': 'Ekart',
                'self': 'Self Delivery'
            };
            return names[courier] || courier;
        }

        function openCreateModal(shipment) {
            document.getElementById('create-order-id').value = shipment.order_id;
            document.getElementById('create-order-number').value = shipment.order_number;
            document.getElementById('create-customer-name').value = shipment.customer_name;
            document.getElementById('create-delivery-address').value = shipment.delivery_address;
            document.getElementById('createModal').classList.add('active');
        }

        function openDirectCreateModal() {
            if (!directOrderContext) {
                return;
            }

            openCreateModal(directOrderContext);
        }

        async function createShipment(e) {
            e.preventDefault();

            const orderId = document.getElementById('create-order-id').value;
            const courier = document.getElementById('create-courier').value;
            const weight = document.getElementById('create-weight').value;
            const method = document.getElementById('create-method').value;
            const pickupDate = document.getElementById('create-pickup-date').value;
            const notes = document.getElementById('create-notes').value;

            try {
                const formData = new FormData();
                formData.append('order_id', orderId);
                formData.append('courier_partner', courier);
                formData.append('weight', weight);
                formData.append('shipping_method', method);
                formData.append('pickup_date', pickupDate);
                formData.append('notes', notes);

                const response = await fetch('create_shipment.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (data.success) {
                    showAlert(data.message + (data.awb_number ? ' AWB: ' + data.awb_number : ''), 'success');
                    closeModal('createModal');
                    document.getElementById('create-form').reset();
                    loadShipments();
                } else {
                    showAlert(data.message, 'error');
                }
            } catch (error) {
                showAlert('Error creating shipment: ' + error.message, 'error');
            }
        }

        async function openTrackModal(shipment) {
            const trackingContent = document.getElementById('tracking-content');
            trackingContent.innerHTML = '<div class="loading">Loading tracking information</div>';
            
            document.getElementById('trackModal').classList.add('active');

            try {
                const response = await fetch('fetch_tracking.php?shipment_id=' + shipment.id);
                const data = await response.json();

                if (!data.success) {
                    throw new Error(data.message);
                }

                let html = `
                    <div class="info-row">
                        <label>AWB Number:</label>
                        <span><strong>${shipment.awb_number}</strong></span>
                    </div>
                    <div class="info-row">
                        <label>Order Number:</label>
                        <span>${shipment.order_number}</span>
                    </div>
                    <div class="info-row">
                        <label>Courier:</label>
                        <span>${getCourierName(shipment.courier_partner)}</span>
                    </div>
                    <div class="info-row">
                        <label>Current Status:</label>
                        <span><span class="badge ${getStatusBadge(shipment.shipment_status)}">${shipment.shipment_status}</span></span>
                    </div>

                    <h3 style="margin: 20px 0 15px; font-size: 16px;">Tracking History</h3>
                    <div class="tracking-timeline">
                `;

                if (data.tracking && data.tracking.length > 0) {
                    data.tracking.forEach((event, index) => {
                        const isCompleted = index < data.tracking.length - 1;
                        const isCurrent = index === data.tracking.length - 1;
                        
                        html += `
                            <div class="tracking-step ${isCompleted ? 'completed' : isCurrent ? 'current' : ''}">
                                <div class="tracking-icon">${isCompleted ? '✓' : '●'}</div>
                                <div class="tracking-info">
                                    <h4>${event.status}</h4>
                                    <p>${event.location || 'N/A'} - ${formatDate(event.timestamp)}</p>
                                    ${event.remarks ? `<p style="margin-top: 4px;"><em>${event.remarks}</em></p>` : ''}
                                </div>
                            </div>
                        `;
                    });
                } else {
                    html += '<p style="color: #6b7280; text-align: center;">No tracking history available yet</p>';
                }

                html += '</div>';

                trackingContent.innerHTML = html;

            } catch (error) {
                trackingContent.innerHTML = `
                    <div class="empty-state">
                        <h3>Error Loading Tracking</h3>
                        <p>${error.message}</p>
                    </div>
                `;
            }
        }

        function openUpdateModal(shipment) {
            document.getElementById('update-shipment-id').value = shipment.id;
            document.getElementById('update-awb').value = shipment.awb_number;
            document.getElementById('updateModal').classList.add('active');
        }

        async function updateTracking(e) {
            e.preventDefault();

            const shipmentId = document.getElementById('update-shipment-id').value;
            const status = document.getElementById('update-status').value;
            const location = document.getElementById('update-location').value;
            const notes = document.getElementById('update-notes').value;
            const podFile = document.getElementById('update-pod').files[0];

            try {
                const formData = new FormData();
                formData.append('shipment_id', shipmentId);
                formData.append('status', status);
                formData.append('location', location);
                formData.append('remarks', notes);
                if (podFile) {
                    formData.append('pod_file', podFile);
                }

                const response = await fetch('update_tracking.php', {
                    method: 'POST',
                    body: formData
                });

                const data = await response.json();

                if (data.success) {
                    showAlert(data.message, 'success');
                    closeModal('updateModal');
                    document.getElementById('update-form').reset();
                    loadShipments();
                } else {
                    showAlert(data.message, 'error');
                }
            } catch (error) {
                showAlert('Error updating tracking: ' + error.message, 'error');
            }
        }

        function switchTab(tab) {
            currentTab = tab;
            document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
            document.querySelector(`[data-tab="${tab}"]`).classList.add('active');
            renderShipments();
        }

        function filterByStatus(status) {
            document.getElementById('status-filter').value = status;
            renderShipments();
        }

        function resetFilters() {
            document.getElementById('search-input').value = '';
            document.getElementById('courier-filter').value = '';
            document.getElementById('status-filter').value = '';
            document.getElementById('date-from').value = '';
            document.getElementById('date-to').value = '';
            renderShipments();
        }

        function openBulkCreateModal() {
            showAlert('Bulk shipment creation feature coming soon!', 'error');
        }

        function exportShipments() {
            window.location.href = 'export_shipments.php?' + new URLSearchParams({
                courier: document.getElementById('courier-filter').value,
                status: document.getElementById('status-filter').value,
                date_from: document.getElementById('date-from').value,
                date_to: document.getElementById('date-to').value
            });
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
            }
        }
    </script>
</body>
</html>
