<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/delivery_workflow.php';

$orderStatusOptions = ['confirmed', 'processing', 'shipped', 'delivered', 'cancelled', 'returned'];

function normalizeVisibleOrderStatus($status): string
{
    $normalized = mhnz_normalize_order_status($status);

    if (in_array($normalized, ['pending', 'confirmed'], true)) {
        return 'confirmed';
    }

    if ($normalized === 'processing') {
        return 'processing';
    }

    if (in_array($normalized, ['packed', 'shipped', 'out_for_delivery'], true)) {
        return 'shipped';
    }

    return $normalized;
}

function getOrderStatusFilterValues($status): array
{
    $normalized = normalizeVisibleOrderStatus($status);

    if ($normalized === 'confirmed') {
        return ['pending', 'confirmed'];
    }

    if ($normalized === 'processing') {
        return ['processing'];
    }

    if ($normalized === 'shipped') {
        return ['packed', 'shipped', 'out_for_delivery'];
    }

    return $normalized !== '' ? [$normalized] : [];
}

function formatOrderStatusLabel($status): string
{
    return ucwords(str_replace('_', ' ', normalizeVisibleOrderStatus($status)));
}

function orderStatusBadgeClass($status): string
{
    return normalizeVisibleOrderStatus($status);
}

/* ===============================
   BULK STATUS UPDATE WITH HISTORY TRACKING
================================ */
if (isset($_POST['bulk_update'], $_POST['bulk_status'], $_POST['order_ids'])) {
    $ids = array_map('intval', $_POST['order_ids']);
    $newStatus = trim((string) $_POST['bulk_status']);
    $note = $_POST['bulk_note'] ?? 'Bulk status update';

    if (!in_array($newStatus, $orderStatusOptions, true)) {
        $bulkError = 'Please select a valid status';
    } elseif (!empty($ids)) {
        try {
            $pdo->beginTransaction();
            
            foreach ($ids as $orderId) {
                // Get old status
                $oldStatusStmt = $pdo->prepare("SELECT order_status FROM orders WHERE id = ?");
                $oldStatusStmt->execute([$orderId]);
                $oldStatus = $oldStatusStmt->fetchColumn();
                
                // Update order
                $stmt = $pdo->prepare("UPDATE orders SET order_status = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$newStatus, $orderId]);
                
                // Insert history
                try {
                    $historyStmt = $pdo->prepare(
                        "INSERT INTO order_status_history 
                        (order_id, old_status, new_status, change_reason, changed_by_role, created_at) 
                        VALUES (?, ?, ?, ?, 'Admin', NOW())"
                    );
                    $historyStmt->execute([$orderId, $oldStatus, $newStatus, $note]);
                } catch (PDOException $e) {}
                
                // Insert timeline
                try {
                    $desc = 'Order status changed from ' . formatOrderStatusLabel($oldStatus) . ' to ' . formatOrderStatusLabel($newStatus) . ' (Bulk)';
                    mhnz_record_order_timeline($pdo, $orderId, 'status_change', 'Bulk Status Updated', $desc, null, 'Admin');
                } catch (PDOException $e) {}
            }
            
            $pdo->commit();
            $bulkSuccess = count($ids) . ' orders updated successfully';
        } catch (Exception $e) {
            $pdo->rollBack();
            $bulkError = 'Error updating orders: ' . $e->getMessage();
        }
    }
}

/* ===============================
   SINGLE ORDER STATUS UPDATE WITH HISTORY TRACKING
================================ */
if (isset($_POST['update_single_status'])) {
    $orderId = (int)$_POST['order_id'];
    $newStatus = trim((string) $_POST['order_status']);
    $note = $_POST['status_note'] ?? '';

    if (!in_array($newStatus, $orderStatusOptions, true)) {
        $updateError = 'Please select a valid order status';
    } else {
    try {
        $pdo->beginTransaction();
        
        // Get old status
        $oldStatusStmt = $pdo->prepare("SELECT order_status FROM orders WHERE id = ?");
        $oldStatusStmt->execute([$orderId]);
        $oldStatus = $oldStatusStmt->fetchColumn();
        
        // Update order
        $stmt = $pdo->prepare("UPDATE orders SET order_status = ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$newStatus, $orderId]);
        
        // Insert history
        try {
            $historyStmt = $pdo->prepare(
                "INSERT INTO order_status_history 
                (order_id, old_status, new_status, change_reason, changed_by_role, created_at) 
                VALUES (?, ?, ?, ?, 'Admin', NOW())"
            );
            $historyStmt->execute([$orderId, $oldStatus, $newStatus, $note]);
        } catch (PDOException $e) {}
        
        // Insert timeline
        try {
            $desc = 'Order status changed from ' . formatOrderStatusLabel($oldStatus) . ' to ' . formatOrderStatusLabel($newStatus);
            mhnz_record_order_timeline($pdo, $orderId, 'status_change', 'Order Status Updated', $desc, null, 'Admin');
        } catch (PDOException $e) {}
        
        $pdo->commit();
        $updateSuccess = 'Order #' . $orderId . ' status updated successfully';
    } catch (Exception $e) {
        $pdo->rollBack();
        $updateError = 'Error updating order: ' . $e->getMessage();
    }
    }
}

/* ===============================
   PAGINATION & FILTERS
================================ */
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 50;
$offset = ($page - 1) * $perPage;

// Build WHERE clause from filters
$where = [];
$params = [];

if (!empty($_GET['search'])) {
    $searchTerm = '%' . $_GET['search'] . '%';
    $where[] = '(id LIKE ? OR order_number LIKE ? OR customer_name LIKE ? OR customer_phone LIKE ?)';
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}
if (!empty($_GET['status'])) {
    $statusFilterValues = getOrderStatusFilterValues($_GET['status']);

    if (!empty($statusFilterValues)) {
        $statusPlaceholders = implode(', ', array_fill(0, count($statusFilterValues), '?'));
        $where[] = "LOWER(REPLACE(REPLACE(COALESCE(order_status, ''), '-', '_'), ' ', '_')) IN ($statusPlaceholders)";
        $params = array_merge($params, $statusFilterValues);
    }
}
if (!empty($_GET['payment_status'])) {
    $where[] = 'payment_status = ?';
    $params[] = $_GET['payment_status'];
}
if (!empty($_GET['payment_method'])) {
    $where[] = 'payment_method = ?';
    $params[] = $_GET['payment_method'];
}
if (!empty($_GET['from_date'])) {
    $where[] = 'DATE(created_at) >= ?';
    $params[] = $_GET['from_date'];
}
if (!empty($_GET['to_date'])) {
    $where[] = 'DATE(created_at) <= ?';
    $params[] = $_GET['to_date'];
}

$whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

/* ===============================
   COUNT TOTAL ORDERS
================================ */
$countSql = "SELECT COUNT(*) FROM orders $whereClause";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalOrders = (int)$countStmt->fetchColumn();
$totalPages = ceil($totalOrders / $perPage);

/* ===============================
   FETCH ORDERS
================================ */
$ordersSql = "SELECT * FROM orders $whereClause ORDER BY created_at DESC LIMIT ? OFFSET ?";
$ordersStmt = $pdo->prepare($ordersSql);
$ordersStmt->execute(array_merge($params, [$perPage, $offset]));
$orders = $ordersStmt->fetchAll(PDO::FETCH_ASSOC);
$selectedOrderStatusFilter = isset($_GET['status']) ? normalizeVisibleOrderStatus($_GET['status']) : '';

/* ===============================
   CALCULATE STATISTICS
================================ */
$statsSql = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN LOWER(REPLACE(REPLACE(COALESCE(order_status, ''), '-', '_'), ' ', '_')) IN ('pending', 'confirmed') THEN 1 ELSE 0 END) as confirmed,
    SUM(CASE WHEN LOWER(REPLACE(REPLACE(COALESCE(order_status, ''), '-', '_'), ' ', '_')) = 'processing' THEN 1 ELSE 0 END) as processing,
    SUM(CASE WHEN LOWER(REPLACE(REPLACE(COALESCE(order_status, ''), '-', '_'), ' ', '_')) IN ('packed', 'shipped', 'out_for_delivery') THEN 1 ELSE 0 END) as shipped,
    SUM(CASE WHEN LOWER(REPLACE(REPLACE(COALESCE(order_status, ''), '-', '_'), ' ', '_')) = 'delivered' THEN 1 ELSE 0 END) as delivered,
    SUM(CASE WHEN LOWER(REPLACE(REPLACE(COALESCE(order_status, ''), '-', '_'), ' ', '_')) = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
    SUM(CASE WHEN LOWER(REPLACE(REPLACE(COALESCE(order_status, ''), '-', '_'), ' ', '_')) = 'returned' THEN 1 ELSE 0 END) as returned
FROM orders";
$statsStmt = $pdo->query($statsSql);
$stats = $statsStmt->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Master List - Order Management</title>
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
        }

        .btn-primary {
            background: white;
            color: #667eea;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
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

        .btn-secondary {
            background: #6c757d;
            color: white;
        }

        .btn-sm {
            padding: 5px 12px;
            font-size: 13px;
        }

        .content {
            padding: 30px;
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 20px;
            border-radius: 12px;
            color: white;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            cursor: pointer;
            transition: transform 0.3s;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .stat-card.confirmed {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
        }

        .stat-card.processing {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
        }

        .stat-card.shipped {
            background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%);
        }

        .stat-card.delivered {
            background: linear-gradient(135deg, #fa709a 0%, #fee140 100%);
        }

        .stat-card.cancelled {
            background: linear-gradient(135deg, #ff0844 0%, #ffb199 100%);
        }

        .stat-card.returned {
            background: linear-gradient(135deg, #6c757d 0%, #adb5bd 100%);
        }

        .stat-label {
            font-size: 13px;
            opacity: 0.9;
            margin-bottom: 5px;
        }

        .stat-value {
            font-size: 32px;
            font-weight: bold;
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

        /* Bulk Actions */
        .bulk-actions-bar {
            background: #fff3cd;
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: none;
            align-items: center;
            gap: 15px;
        }

        .bulk-actions-bar.active {
            display: flex;
        }

        .bulk-actions-bar select {
            padding: 8px 12px;
            border: 1px solid #ffc107;
            border-radius: 6px;
            background: white;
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

        /* Status Badges */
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
            color: #856404;
        }

        .badge-confirmed {
            background: #cfe2ff;
            color: #084298;
        }

        .badge-processing {
            background: #cff4fc;
            color: #055160;
        }

        .badge-packed {
            background: #e7d6ff;
            color: #5a189a;
        }

        .badge-shipped {
            background: #d1e7dd;
            color: #0f5132;
        }

        .badge-out_for_delivery {
            background: #dbeafe;
            color: #1d4ed8;
        }

        .badge-delivered {
            background: #d1e7dd;
            color: #0a3622;
        }

        .badge-cancelled {
            background: #f8d7da;
            color: #842029;
        }

        .badge-returned {
            background: #d3d3d4;
            color: #41464b;
        }

        .badge-cod {
            background: #fff3cd;
            color: #664d03;
        }

        .badge-online {
            background: #d1e7dd;
            color: #0f5132;
        }

        .badge-paid {
            background: #d1e7dd;
            color: #0a3622;
        }

        .badge-unpaid {
            background: #f8d7da;
            color: #842029;
        }

        .badge-priority-normal {
            background: #e9ecef;
            color: #495057;
        }

        .badge-priority-high {
            background: #fff3cd;
            color: #664d03;
        }

        .badge-priority-urgent {
            background: #f8d7da;
            color: #842029;
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 5px;
            flex-wrap: wrap;
        }

        /* Pagination */
        .pagination {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 0;
            border-top: 1px solid #dee2e6;
            margin-top: 20px;
        }

        .pagination-info {
            color: #6c757d;
            font-size: 14px;
        }

        .pagination-buttons {
            display: flex;
            gap: 5px;
        }

        .page-btn {
            padding: 8px 12px;
            border: 1px solid #dee2e6;
            background: white;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.3s;
        }

        .page-btn:hover {
            background: #667eea;
            color: white;
            border-color: #667eea;
        }

        .page-btn.active {
            background: #667eea;
            color: white;
            border-color: #667eea;
        }

        .page-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .page-btn.disabled {
            opacity: 0.5;
            cursor: not-allowed;
            pointer-events: none;
        }

        /* Checkbox */
        input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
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

        .empty-state h3 {
            font-size: 20px;
            margin-bottom: 10px;
        }

        /* Loading Spinner */
        .loading {
            text-align: center;
            padding: 40px;
        }

        .spinner {
            border: 4px solid #f3f3f3;
            border-top: 4px solid #667eea;
            border-radius: 50%;
            width: 40px;
            height: 40px;
            animation: spin 1s linear infinite;
            margin: 0 auto;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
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
            max-width: 500px;
            width: 90%;
            box-shadow: 0 10px 40px rgba(0,0,0,0.3);
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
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

        .status-modal .modal-content {
            max-width: 720px;
            width: min(720px, 94vw);
        }

        .modal-subtitle {
            color: #6c757d;
            font-size: 14px;
            margin-bottom: 22px;
        }

        .modal-order-summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 14px;
            margin-bottom: 24px;
        }

        .modal-summary-card {
            padding: 16px;
            border-radius: 12px;
            background: #f8f9fa;
            border: 1px solid #e9ecef;
        }

        .modal-summary-card span {
            display: block;
            font-size: 12px;
            font-weight: 700;
            color: #6c757d;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            margin-bottom: 8px;
        }

        .modal-summary-card strong {
            font-size: 18px;
            color: #212529;
        }

        .status-option-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 12px;
            margin-bottom: 22px;
        }

        .status-option {
            position: relative;
        }

        .status-option input {
            position: absolute;
            opacity: 0;
            pointer-events: none;
        }

        .status-option label {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 54px;
            padding: 12px 14px;
            border-radius: 12px;
            border: 2px solid #dbe3f1;
            background: #ffffff;
            color: #334155;
            cursor: pointer;
            font-size: 15px;
            font-weight: 700;
            text-align: center;
            transition: all 0.25s ease;
        }

        .status-option label:hover {
            border-color: #667eea;
            background: #f6f8ff;
            transform: translateY(-1px);
        }

        .status-option input:checked + label {
            border-color: #667eea;
            background: linear-gradient(135deg, #eef2ff 0%, #f8f5ff 100%);
            color: #4c1d95;
            box-shadow: 0 10px 24px rgba(102, 126, 234, 0.18);
        }

        .modal-form-group {
            margin-bottom: 22px;
        }

        .modal-form-group label {
            display: block;
            margin-bottom: 8px;
            font-size: 14px;
            font-weight: 700;
            color: #343a40;
        }

        .modal-form-group textarea {
            width: 100%;
            min-height: 96px;
            padding: 12px 14px;
            border: 1px solid #ced4da;
            border-radius: 10px;
            font-size: 14px;
            font-family: 'Times New Roman', Times, serif;
            resize: vertical;
        }

        .modal-form-group textarea:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.12);
        }

        .modal-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }

        /* Quick Filters */
        .quick-filters {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }

        .quick-filter-btn {
            padding: 8px 16px;
            border: 2px solid #667eea;
            background: white;
            color: #667eea;
            border-radius: 20px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s;
        }

        .quick-filter-btn:hover,
        .quick-filter-btn.active {
            background: #667eea;
            color: white;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .header {
                flex-direction: column;
                gap: 15px;
            }

            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .filters-row {
                grid-template-columns: 1fr;
            }

            table {
                font-size: 12px;
            }

            thead th,
            tbody td {
                padding: 8px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <h1>📦 Order Master List</h1>
            <div class="header-actions">
                <a href="dashboard.php" class="btn btn-primary">← Back to Dashboard</a>
                <button class="btn btn-success" onclick="exportToExcel()">📥 Export Excel</button>
                <button class="btn btn-info" onclick="refreshOrders()">🔄 Refresh</button>
            </div>
        </div>

        <div class="content">
            <?php if (isset($bulkSuccess)): ?>
                <div style="padding: 15px; background: #d1e7dd; color: #0a3622; border-radius: 8px; margin-bottom: 20px;">
                    ✓ <?= htmlspecialchars($bulkSuccess) ?>
                </div>
            <?php endif; ?>
            <?php if (isset($bulkError)): ?>
                <div style="padding: 15px; background: #f8d7da; color: #842029; border-radius: 8px; margin-bottom: 20px;">
                    ✗ <?= htmlspecialchars($bulkError) ?>
                </div>
            <?php endif; ?>
            <?php if (isset($updateSuccess)): ?>
                <div style="padding: 15px; background: #d1e7dd; color: #0a3622; border-radius: 8px; margin-bottom: 20px;">
                    ✓ <?= htmlspecialchars($updateSuccess) ?>
                </div>
            <?php endif; ?>
            <?php if (isset($updateError)): ?>
                <div style="padding: 15px; background: #f8d7da; color: #842029; border-radius: 8px; margin-bottom: 20px;">
                    ✗ <?= htmlspecialchars($updateError) ?>
                </div>
            <?php endif; ?>
            
            <!-- Stats Cards -->
            <div class="stats-grid">
                <div class="stat-card" onclick="filterByStatus('all')">
                    <div class="stat-label">Total Orders</div>
                    <div class="stat-value"><?= number_format($stats['total'] ?? 0) ?></div>
                </div>
                <div class="stat-card confirmed" onclick="filterByStatus('confirmed')">
                    <div class="stat-label">Confirmed</div>
                    <div class="stat-value"><?= number_format($stats['confirmed'] ?? 0) ?></div>
                </div>
                <div class="stat-card processing" onclick="filterByStatus('processing')">
                    <div class="stat-label">Processing</div>
                    <div class="stat-value"><?= number_format($stats['processing'] ?? 0) ?></div>
                </div>
                <div class="stat-card shipped" onclick="filterByStatus('shipped')">
                    <div class="stat-label">Shipped</div>
                    <div class="stat-value"><?= number_format($stats['shipped'] ?? 0) ?></div>
                </div>
                <div class="stat-card delivered" onclick="filterByStatus('delivered')">
                    <div class="stat-label">Delivered</div>
                    <div class="stat-value"><?= number_format($stats['delivered'] ?? 0) ?></div>
                </div>
                <div class="stat-card cancelled" onclick="filterByStatus('cancelled')">
                    <div class="stat-label">Cancelled</div>
                    <div class="stat-value"><?= number_format($stats['cancelled'] ?? 0) ?></div>
                </div>
                <div class="stat-card returned" onclick="filterByStatus('returned')">
                    <div class="stat-label">Returned</div>
                    <div class="stat-value"><?= number_format($stats['returned'] ?? 0) ?></div>
                </div>
            </div>

            <!-- Quick Filters -->
            <div class="quick-filters">
                <button class="quick-filter-btn active" onclick="filterByTime('all')">All Time</button>
                <button class="quick-filter-btn" onclick="filterByTime('today')">Today</button>
                <button class="quick-filter-btn" onclick="filterByTime('yesterday')">Yesterday</button>
                <button class="quick-filter-btn" onclick="filterByTime('week')">This Week</button>
                <button class="quick-filter-btn" onclick="filterByTime('month')">This Month</button>
                <button class="quick-filter-btn" onclick="filterByTime('cod')">COD Only</button>
                <button class="quick-filter-btn" onclick="filterByTime('online')">Online Payment</button>
                <button class="quick-filter-btn" onclick="filterByTime('urgent')">Urgent Orders</button>
            </div>

            <!-- Advanced Filters -->
            <form method="GET" action="" id="filter-form">
                <div class="filters">
                    <div class="filters-row">
                        <div class="form-group">
                            <label>Search</label>
                            <input type="text" class="form-control" name="search" id="search-input" 
                                   value="<?= htmlspecialchars($_GET['search'] ?? '') ?>"
                                   placeholder="Order ID, Customer Name, Phone...">
                        </div>
                        <div class="form-group">
                            <label>Order Status</label>
                            <select class="form-control" name="status" id="filter-status">
                                <option value="">All Status</option>
                                <option value="confirmed" <?= $selectedOrderStatusFilter === 'confirmed' ? 'selected' : '' ?>>Confirmed</option>
                                <option value="processing" <?= $selectedOrderStatusFilter === 'processing' ? 'selected' : '' ?>>Processing</option>
                                <option value="shipped" <?= $selectedOrderStatusFilter === 'shipped' ? 'selected' : '' ?>>Shipped</option>
                                <option value="delivered" <?= $selectedOrderStatusFilter === 'delivered' ? 'selected' : '' ?>>Delivered</option>
                                <option value="cancelled" <?= $selectedOrderStatusFilter === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                                <option value="returned" <?= $selectedOrderStatusFilter === 'returned' ? 'selected' : '' ?>>Returned</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Payment Status</label>
                            <select class="form-control" name="payment_status" id="filter-payment-status">
                                <option value="">All</option>
                                <option value="pending" <?= ($_GET['payment_status'] ?? '') === 'pending' ? 'selected' : '' ?>>Pending</option>
                                <option value="paid" <?= ($_GET['payment_status'] ?? '') === 'paid' ? 'selected' : '' ?>>Paid</option>
                                <option value="failed" <?= ($_GET['payment_status'] ?? '') === 'failed' ? 'selected' : '' ?>>Failed</option>
                                <option value="refunded" <?= ($_GET['payment_status'] ?? '') === 'refunded' ? 'selected' : '' ?>>Refunded</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Payment Method</label>
                            <select class="form-control" name="payment_method" id="filter-payment-method">
                                <option value="">All</option>
                                <option value="COD" <?= ($_GET['payment_method'] ?? '') === 'COD' ? 'selected' : '' ?>>Cash on Delivery</option>
                                <option value="ONLINE" <?= ($_GET['payment_method'] ?? '') === 'ONLINE' ? 'selected' : '' ?>>Online Payment</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>From Date</label>
                            <input type="date" class="form-control" name="from_date" id="filter-from-date"
                                   value="<?= htmlspecialchars($_GET['from_date'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label>To Date</label>
                            <input type="date" class="form-control" name="to_date" id="filter-to-date"
                                   value="<?= htmlspecialchars($_GET['to_date'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="filter-actions">
                        <button type="submit" class="btn btn-primary">🔍 Apply Filters</button>
                        <a href="order_master_list.php" class="btn btn-secondary">🔄 Reset</a>
                    </div>
                </div>
            </form>

            <!-- Bulk Actions Bar -->
            <form method="POST" action="" id="bulk-update-form">
                <input type="hidden" name="bulk_update" value="1">
                <div class="bulk-actions-bar" id="bulk-actions-bar">
                    <input type="checkbox" id="select-all-checkbox" onchange="selectAllOrders(this.checked)">
                    <strong><span id="selected-count">0</span> selected</strong>
                    <select name="bulk_status" class="form-control" style="width: auto;" required>
                        <option value="">-- Select New Status --</option>
                        <?php foreach ($orderStatusOptions as $statusOption): ?>
                            <option value="<?= $statusOption ?>"><?= htmlspecialchars(formatOrderStatusLabel($statusOption)) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="text" name="bulk_note" class="form-control" style="width: 250px;" 
                           placeholder="Note (optional)">
                    <button type="submit" class="btn btn-primary btn-sm" onclick="return confirmBulkUpdate()">
                        💾 Update Status
                    </button>
                    <button type="button" class="btn btn-secondary btn-sm" onclick="clearSelection()">Clear Selection</button>
                </div>
            </form>

            <!-- Orders Table -->
            <div class="table-container">
                <table id="orders-table">
                    <thead>
                        <tr>
                            <th><input type="checkbox" id="header-checkbox" onchange="toggleAllCheckboxes(this.checked)"></th>
                            <th>Order #</th>
                            <th>Date</th>
                            <th>Customer</th>
                            <th>Phone</th>
                            <th>Amount</th>
                            <th>Payment</th>
                            <th>Status</th>
                            <th>Priority</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="orders-tbody">
                        <?php if (empty($orders)): ?>
                            <tr>
                                <td colspan="10">
                                    <div class="empty-state">
                                        <div class="empty-state-icon">📦</div>
                                        <h3>No Orders Found</h3>
                                        <p>No orders match your current filters.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($orders as $order): ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" class="order-checkbox" 
                                               name="order_ids[]" 
                                               value="<?= $order['id'] ?>" 
                                               form="bulk-update-form"
                                               onchange="updateSelectionCount()">
                                    </td>
                                    <td><strong><?= htmlspecialchars(generate_order_number($order['id'], $order['created_at'])) ?></strong></td>
                                    <td><?= date('d-m-Y h:i A', strtotime($order['created_at'])) ?></td>
                                    <td><?= htmlspecialchars($order['customer_name'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars($order['customer_phone'] ?? 'N/A') ?></td>
                                    <td><strong>₹<?= number_format($order['total_amount'] ?? 0, 2) ?></strong></td>
                                    <td>
                                        <span class="badge badge-<?= $order['payment_method'] == 'COD' ? 'cod' : 'online' ?>">
                                            <?= htmlspecialchars($order['payment_method']) ?>
                                        </span>
                                        <span class="badge badge-<?= $order['payment_status'] == 'pending' ? 'unpaid' : 'paid' ?>">
                                            <?= htmlspecialchars($order['payment_status']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge badge-<?= htmlspecialchars(orderStatusBadgeClass($order['order_status'])) ?>">
                                            <?= htmlspecialchars(formatOrderStatusLabel($order['order_status'])) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge badge-priority-<?= strtolower($order['priority'] ?? 'normal') ?>">
                                            <?= htmlspecialchars($order['priority'] ?? 'Normal') ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <a href="order_view.php?id=<?= $order['id'] ?>" 
                                               class="btn btn-info btn-sm" title="View Details">👁️</a>
                                            <a href="order_view.php?id=<?= $order['id'] ?>#status-management" 
                                               class="btn btn-success btn-sm" title="Update Status">📝</a>
                                            <a href="order_print_preview.php?order_id=<?= $order['id'] ?>" 
                                               class="btn btn-primary btn-sm" title="Print Bill">🖨️</a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <div class="pagination" id="pagination">
                <div class="pagination-info">
                    Showing <strong><?= $offset + 1 ?></strong> to <strong><?= min($offset + $perPage, $totalOrders) ?></strong> 
                    of <strong><?= number_format($totalOrders) ?></strong> orders
                    (Page <?= $page ?> of <?= max(1, $totalPages) ?>)
                </div>
                <div class="pagination-buttons">
                    <?php
                    // Build query params for pagination links
                    $queryParams = $_GET;
                    unset($queryParams['page']);
                    $queryString = http_build_query($queryParams);
                    $baseUrl = '?' . ($queryString ? $queryString . '&' : '');
                    ?>
                    
                    <a href="<?= $baseUrl ?>page=1" class="page-btn <?= $page == 1 ? 'disabled' : '' ?>">«</a>
                    <a href="<?= $baseUrl ?>page=<?= max(1, $page - 1) ?>" class="page-btn <?= $page == 1 ? 'disabled' : '' ?>">‹</a>
                    
                    <?php
                    $startPage = max(1, $page - 2);
                    $endPage = min($totalPages, $page + 2);
                    
                    for ($i = $startPage; $i <= $endPage; $i++):
                    ?>
                        <a href="<?= $baseUrl ?>page=<?= $i ?>" 
                           class="page-btn <?= $i == $page ? 'active' : '' ?>">
                            <?= $i ?>
                        </a>
                    <?php endfor; ?>
                    
                    <a href="<?= $baseUrl ?>page=<?= min($totalPages, $page + 1) ?>" 
                       class="page-btn <?= $page == $totalPages ? 'disabled' : '' ?>">›</a>
                    <a href="<?= $baseUrl ?>page=<?= $totalPages ?>" 
                       class="page-btn <?= $page == $totalPages ? 'disabled' : '' ?>">»</a>
                </div>
            </div>
        </div>
    </div>

    <div class="modal status-modal" id="status-update-modal" aria-hidden="true">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Update Order Status</h3>
                <button type="button" class="close-btn" onclick="closeStatusModal()" aria-label="Close">&times;</button>
            </div>
            <p class="modal-subtitle">Update the current order status from this page by selecting one of the options below.</p>

            <form method="POST" action="" id="single-status-form">
                <input type="hidden" name="update_single_status" value="1">
                <input type="hidden" name="order_id" id="modal-order-id">

                <div class="modal-order-summary">
                    <div class="modal-summary-card">
                        <span>Order Number</span>
                        <strong id="modal-order-number">-</strong>
                    </div>
                    <div class="modal-summary-card">
                        <span>Current Status</span>
                        <strong><span class="badge badge-confirmed" id="modal-current-status">Confirmed</span></strong>
                    </div>
                    <div class="modal-summary-card">
                        <span>New Status</span>
                        <strong><span class="badge badge-confirmed" id="modal-selected-status">Confirmed</span></strong>
                    </div>
                </div>

                <div class="modal-form-group">
                    <label>Select New Status</label>
                    <div class="status-option-grid">
                        <?php foreach ($orderStatusOptions as $statusOption): ?>
                            <div class="status-option">
                                <input type="radio"
                                       name="order_status"
                                       id="modal-status-<?= $statusOption ?>"
                                       value="<?= $statusOption ?>">
                                <label for="modal-status-<?= $statusOption ?>"><?= htmlspecialchars(formatOrderStatusLabel($statusOption)) ?></label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="modal-form-group">
                    <label for="modal-status-note">Status Note</label>
                    <textarea name="status_note" id="modal-status-note" placeholder="Optional note about this status change"></textarea>
                </div>

                <div class="modal-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeStatusModal()">Cancel</button>
                    <button type="submit" class="btn btn-success">Update Status</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Checkbox selection tracking
        function toggleAllCheckboxes(checked) {
            document.querySelectorAll('.order-checkbox').forEach(checkbox => {
                checkbox.checked = checked;
            });
            updateSelectionCount();
        }

        function selectAllOrders(checked) {
            toggleAllCheckboxes(checked);
        }

        function updateSelectionCount() {
            const checkedBoxes = document.querySelectorAll('.order-checkbox:checked');
            const count = checkedBoxes.length;
            document.getElementById('selected-count').textContent = count;
            const bar = document.getElementById('bulk-actions-bar');
            if (count > 0) {
                bar.classList.add('active');
            } else {
                bar.classList.remove('active');
            }
            
            // Sync header checkbox
            const allBoxes = document.querySelectorAll('.order-checkbox');
            const headerCheckbox = document.getElementById('header-checkbox');
            headerCheckbox.checked = count === allBoxes.length && count > 0;
        }

        function clearSelection() {
            document.querySelectorAll('.order-checkbox').forEach(checkbox => {
                checkbox.checked = false;
            });
            document.getElementById('header-checkbox').checked = false;
            updateSelectionCount();
        }

        const statusModal = document.getElementById('status-update-modal');
        const modalOrderId = document.getElementById('modal-order-id');
        const modalOrderNumber = document.getElementById('modal-order-number');
        const modalCurrentStatus = document.getElementById('modal-current-status');
        const modalSelectedStatus = document.getElementById('modal-selected-status');
        const modalStatusNote = document.getElementById('modal-status-note');
        const modalStatusInputs = document.querySelectorAll('#single-status-form input[name="order_status"]');
        const allowedStatuses = <?= json_encode($orderStatusOptions) ?>;

        function normalizeStatusValue(status) {
            const normalized = String(status || '')
                .trim()
                .toLowerCase()
                .replace(/[\s-]+/g, '_');

            if (normalized === 'pending') {
                return 'confirmed';
            }

            if (normalized === 'packed') {
                return 'shipped';
            }

            if (normalized === 'out_for_delivery') {
                return 'shipped';
            }

            return allowedStatuses.includes(normalized) ? normalized : 'confirmed';
        }

        function formatStatusLabel(status) {
            return String(normalizeStatusValue(status) || 'confirmed')
                .replace(/_/g, ' ')
                .replace(/\b\w/g, char => char.toUpperCase());
        }

        function setStatusBadge(element, status) {
            if (!element) {
                return;
            }

            const normalized = normalizeStatusValue(status);
            element.className = 'badge badge-' + normalized;
            element.textContent = formatStatusLabel(normalized);
        }

        function setSelectedStatus(status) {
            const normalized = normalizeStatusValue(status);
            let matchedInput = null;

            modalStatusInputs.forEach(input => {
                const isMatch = input.value === normalized;
                input.checked = isMatch;
                if (isMatch) {
                    matchedInput = input;
                }
            });

            if (!matchedInput && modalStatusInputs.length > 0) {
                modalStatusInputs[0].checked = true;
                matchedInput = modalStatusInputs[0];
            }

            setStatusBadge(modalSelectedStatus, matchedInput ? matchedInput.value : normalized);
        }

        function openStatusModal(orderId, orderNumber, currentStatus) {
            if (!statusModal) {
                return;
            }

            modalOrderId.value = orderId;
            modalOrderNumber.textContent = orderNumber || ('#' + orderId);
            modalStatusNote.value = '';

            setStatusBadge(modalCurrentStatus, currentStatus);
            setSelectedStatus(currentStatus);

            statusModal.classList.add('active');
            statusModal.setAttribute('aria-hidden', 'false');
        }

        function closeStatusModal() {
            if (!statusModal) {
                return;
            }

            statusModal.classList.remove('active');
            statusModal.setAttribute('aria-hidden', 'true');
        }

        function confirmBulkUpdate() {
            const checkedBoxes = document.querySelectorAll('.order-checkbox:checked');
            const count = checkedBoxes.length;
            const status = document.querySelector('select[name="bulk_status"]').value;
            
            if (count === 0) {
                alert('Please select at least one order');
                return false;
            }
            
            if (!status) {
                alert('Please select a status');
                return false;
            }
            
            return confirm(`Are you sure you want to update ${count} order(s) to ${formatStatusLabel(status)}?`);
        }

        // Filter by status from stat cards
        function filterByStatus(status) {
            const form = document.getElementById('filter-form');
            const statusSelect = document.getElementById('filter-status');
            
            if (status === 'all') {
                statusSelect.value = '';
            } else {
                statusSelect.value = status;
            }
            
            form.submit();
        }

        // Quick time filters
        function filterByTime(period) {
            const form = document.getElementById('filter-form');
            const fromDate = document.getElementById('filter-from-date');
            const toDate = document.getElementById('filter-to-date');
            const paymentMethod = document.getElementById('filter-payment-method');
            
            const today = new Date();
            let from = '';
            let to = today.toISOString().split('T')[0];
            
            switch(period) {
                case 'today':
                    from = to;
                    fromDate.value = from;
                    toDate.value = to;
                    form.submit();
                    break;
                case 'yesterday':
                    const yesterday = new Date(today);
                    yesterday.setDate(yesterday.getDate() - 1);
                    from = yesterday.toISOString().split('T')[0];
                    fromDate.value = from;
                    toDate.value = from;
                    form.submit();
                    break;
                case 'week':
                    const weekAgo = new Date(today);
                    weekAgo.setDate(weekAgo.getDate() - 7);
                    fromDate.value = weekAgo.toISOString().split('T')[0];
                    toDate.value = to;
                    form.submit();
                    break;
                case 'month':
                    const monthAgo = new Date(today);
                    monthAgo.setMonth(monthAgo.getMonth() - 1);
                    fromDate.value = monthAgo.toISOString().split('T')[0];
                    toDate.value = to;
                    form.submit();
                    break;
                case 'cod':
                    paymentMethod.value = 'COD';
                    form.submit();
                    break;
                case 'online':
                    paymentMethod.value = 'ONLINE';
                    form.submit();
                    break;
                case 'urgent':
                    alert('Urgent filter requires database modification');
                    break;
                case 'all':
                default:
                    window.location.href = 'order_master_list.php';
                    break;
            }
        }

        // Action functions
        function refreshOrders() {
            window.location.reload();
        }

        function exportToExcel() {
            window.location.href = 'export_orders.php?' + new URLSearchParams(<?= json_encode($_GET) ?>);
        }

        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            updateSelectionCount();

            modalStatusInputs.forEach(input => {
                input.addEventListener('change', function() {
                    if (this.checked) {
                        setStatusBadge(modalSelectedStatus, this.value);
                    }
                });
            });

            document.querySelectorAll('a[href*="#status-management"]').forEach(link => {
                link.addEventListener('click', function(event) {
                    event.preventDefault();

                    const row = this.closest('tr');
                    const url = new URL(this.href, window.location.href);
                    const orderId = url.searchParams.get('id') || '';
                    const orderNumber = row?.querySelector('td:nth-child(2) strong')?.textContent.trim() || ('#' + orderId);
                    const currentStatus = row?.querySelector('td:nth-child(8) .badge')?.textContent.trim() || 'Confirmed';

                    openStatusModal(orderId, orderNumber, currentStatus);
                });
            });

            if (statusModal) {
                statusModal.addEventListener('click', function(event) {
                    if (event.target === statusModal) {
                        closeStatusModal();
                    }
                });
            }

            document.addEventListener('keydown', function(event) {
                if (event.key === 'Escape' && statusModal && statusModal.classList.contains('active')) {
                    closeStatusModal();
                }
            });
        });
    </script>
</body>
</html>
