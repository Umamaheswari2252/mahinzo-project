<?php
/**
 * Pre-Booking Orders Management
 * Professional admin interface to manage customer pre-booking requests
 */

session_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';

// Check authentication
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../frontend/login.php');
    exit;
}

/* ===============================
   FILTERS & SEARCH
================================ */
$statusFilter = $_GET['status'] ?? 'all';
$shopFilter = $_GET['shop_id'] ?? '';
$searchQuery = trim($_GET['q'] ?? '');
$fromDate = $_GET['from_date'] ?? '';
$toDate = $_GET['to_date'] ?? '';

/* ===============================
   BUILD WHERE CLAUSE
================================ */
$whereConditions = [];
$params = [];

if ($statusFilter !== 'all') {
    $whereConditions[] = 'p.status = ?';
    $params[] = $statusFilter;
}

if ($shopFilter !== '' && is_numeric($shopFilter)) {
    $whereConditions[] = 'p.shop_id = ?';
    $params[] = (int)$shopFilter;
}

if ($searchQuery !== '') {
    $whereConditions[] = '(p.customer_name LIKE ? OR p.customer_phone LIKE ? OR p.id LIKE ?)';
    $searchParam = '%' . $searchQuery . '%';
    $params[] = $searchParam;
    $params[] = $searchParam;
    $params[] = $searchParam;
}

if ($fromDate !== '') {
    $whereConditions[] = 'DATE(p.created_at) >= ?';
    $params[] = $fromDate;
}

if ($toDate !== '') {
    $whereConditions[] = 'DATE(p.created_at) <= ?';
    $params[] = $toDate;
}

$whereSQL = !empty($whereConditions) ? 'WHERE ' . implode(' AND ', $whereConditions) : '';

/* ===============================
   FETCH PREBOOKINGS
================================ */
$query = "
    SELECT 
        p.*,
        pm.display_name as product_display_name,
        pm.tamil_name as product_tamil_name,
        s.shop_name as shop_name
    FROM prebookings p
    LEFT JOIN product_master pm ON pm.id = p.product_master_id
    LEFT JOIN shops s ON s.id = p.shop_id
    $whereSQL
    ORDER BY 
        CASE p.status
            WHEN 'pending' THEN 1
            WHEN 'confirmed' THEN 2
            WHEN 'completed' THEN 3
            WHEN 'cancelled' THEN 4
        END,
        p.created_at DESC
";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$prebookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   STATISTICS
================================ */
$stats = $pdo->query("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'confirmed' THEN 1 ELSE 0 END) as confirmed,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
        SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
        SUM(total_amount) as total_revenue
    FROM prebookings
")->fetch(PDO::FETCH_ASSOC);

/* ===============================
   SHOPS FOR FILTER
================================ */
$shops = $pdo->query("
    SELECT DISTINCT s.id, s.shop_name as name
    FROM shops s
    INNER JOIN prebookings p ON p.shop_id = s.id
    ORDER BY s.shop_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pre-Booking Orders Management - Mahinzo</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Times New Roman', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #ff6600 0%, #ff8833 100%);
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
            background: linear-gradient(135deg, #ff6600 0%, #ff8833 100%);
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
            color: #ff6600;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.2);
        }

        .btn-success {
            background: #28a745;
            color: white;
        }

        .btn-info {
            background: #17a2b8;
            color: white;
        }

        .btn-sm {
            padding: 6px 12px;
            font-size: 13px;
        }

        .content {
            padding: 30px;
        }

        /* Statistics Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: linear-gradient(135deg, #fff 0%, #f8f9fa 100%);
            padding: 20px;
            border-radius: 12px;
            border-left: 4px solid;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .stat-card.total {
            border-color: #667eea;
        }

        .stat-card.pending {
            border-color: #ffc107;
        }

        .stat-card.confirmed {
            border-color: #28a745;
        }

        .stat-card.completed {
            border-color: #6c757d;
        }

        .stat-card.cancelled {
            border-color: #dc3545;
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
            border: 2px solid #dee2e6;
            border-radius: 8px;
            font-size: 14px;
            transition: all 0.3s;
        }

        .form-control:focus {
            outline: none;
            border-color: #ff6600;
        }

        .quick-filters {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .quick-filter-btn {
            padding: 8px 16px;
            border: 2px solid #dee2e6;
            background: white;
            border-radius: 8px;
            cursor: pointer;
            font-size: 13px;
            font-weight: 600;
            transition: all 0.3s;
        }

        .quick-filter-btn:hover {
            background: #ff6600;
            color: white;
            border-color: #ff6600;
        }

        .quick-filter-btn.active {
            background: #ff6600;
            color: white;
            border-color: #ff6600;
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
            background: linear-gradient(135deg, #ff6600 0%, #ff8833 100%);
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
            background-color: #fff8f0;
        }

        tbody td {
            padding: 12px;
            font-size: 14px;
        }

        /* Status Badges */
        .badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            display: inline-block;
        }

        .badge-pending {
            background: #ffc107;
            color: #000;
        }

        .badge-confirmed {
            background: #28a745;
            color: white;
        }

        .badge-completed {
            background: #6c757d;
            color: white;
        }

        .badge-cancelled {
            background: #dc3545;
            color: white;
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 5px;
        }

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
            <h1><i class="fa fa-calendar-check"></i> Pre-Booking Orders</h1>
            <div class="header-actions">
                <a href="dashboard.php" class="btn btn-primary">← Back to Dashboard</a>
                <button class="btn btn-info" onclick="window.location.reload()">🔄 Refresh</button>
            </div>
        </div>

        <div class="content">
            <!-- Statistics -->
            <div class="stats-grid">
                <div class="stat-card total">
                    <div class="stat-label">Total Pre-Bookings</div>
                    <div class="stat-value"><?= number_format($stats['total']) ?></div>
                </div>
                <div class="stat-card pending">
                    <div class="stat-label">Pending</div>
                    <div class="stat-value"><?= number_format($stats['pending']) ?></div>
                </div>
                <div class="stat-card confirmed">
                    <div class="stat-label">Confirmed</div>
                    <div class="stat-value"><?= number_format($stats['confirmed']) ?></div>
                </div>
                <div class="stat-card completed">
                    <div class="stat-label">Completed</div>
                    <div class="stat-value"><?= number_format($stats['completed']) ?></div>
                </div>
                <div class="stat-card cancelled">
                    <div class="stat-label">Cancelled</div>
                    <div class="stat-value"><?= number_format($stats['cancelled']) ?></div>
                </div>
            </div>

            <!-- Filters -->
            <div class="filters">
                <form method="get" id="filterForm">
                    <div class="filters-row">
                        <div class="form-group">
                            <label>Status</label>
                            <select class="form-control" name="status" id="filter-status">
                                <option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All Status</option>
                                <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
                                <option value="confirmed" <?= $statusFilter === 'confirmed' ? 'selected' : '' ?>>Confirmed</option>
                                <option value="completed" <?= $statusFilter === 'completed' ? 'selected' : '' ?>>Completed</option>
                                <option value="cancelled" <?= $statusFilter === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Shop</label>
                            <select class="form-control" name="shop_id" id="filter-shop">
                                <option value="">All Shops</option>
                                <?php foreach ($shops as $shop): ?>
                                    <option value="<?= $shop['id'] ?>" <?= $shopFilter == $shop['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($shop['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Search</label>
                            <input type="text" class="form-control" name="q" placeholder="Search by ID, name, phone..." value="<?= htmlspecialchars($searchQuery) ?>">
                        </div>
                        <div class="form-group">
                            <label>From Date</label>
                            <input type="date" class="form-control" name="from_date" value="<?= htmlspecialchars($fromDate) ?>">
                        </div>
                        <div class="form-group">
                            <label>To Date</label>
                            <input type="date" class="form-control" name="to_date" value="<?= htmlspecialchars($toDate) ?>">
                        </div>
                    </div>
                    <div style="display: flex; gap: 10px;">
                        <button type="submit" class="btn btn-primary">Apply Filters</button>
                        <a href="prebooking_orders.php" class="btn" style="background: #6c757d; color: white;">Reset</a>
                    </div>
                </form>
            </div>

            <!-- Table -->
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>Booking #</th>
                            <th>Date</th>
                            <th>Customer</th>
                            <th>Phone</th>
                            <th>Product</th>
                            <th>Quantity</th>
                            <th>Amount</th>
                            <th>Delivery Date</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($prebookings)): ?>
                            <tr>
                                <td colspan="10">
                                    <div class="empty-state">
                                        <div class="empty-state-icon">📦</div>
                                        <h3>No Pre-Bookings Found</h3>
                                        <p>No pre-booking orders match your current filters.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($prebookings as $booking): ?>
                                <tr>
                                    <td><strong>#PB<?= str_pad($booking['id'], 6, '0', STR_PAD_LEFT) ?></strong></td>
                                    <td><?= date('d-m-Y h:i A', strtotime($booking['created_at'])) ?></td>
                                    <td><?= htmlspecialchars($booking['customer_name']) ?></td>
                                    <td><?= htmlspecialchars($booking['customer_phone']) ?></td>
                                    <td><?= htmlspecialchars($booking['product_name']) ?></td>
                                    <td><?= number_format($booking['quantity'], 2) ?> kg</td>
                                    <td><strong>₹<?= number_format($booking['total_amount'], 2) ?></strong></td>
                                    <td><?= date('d-m-Y', strtotime($booking['delivery_date'])) ?></td>
                                    <td>
                                        <span class="badge badge-<?= $booking['status'] ?>">
                                            <?= ucfirst($booking['status']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <a href="view_prebooking.php?id=<?= $booking['id'] ?>" 
                                               class="btn btn-info btn-sm" title="View Details">👁️</a>
                                            <?php if ($booking['status'] === 'pending'): ?>
                                                <button class="btn btn-success btn-sm" 
                                                        onclick="confirmBooking(<?= $booking['id'] ?>)" 
                                                        title="Confirm">✓</button>
                                                <button class="btn" style="background: #dc3545; color: white;" 
                                                        onclick="rejectBooking(<?= $booking['id'] ?>)" 
                                                        title="Reject" class="btn-sm">✗</button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        function confirmBooking(id) {
            if (!confirm('Are you sure you want to confirm this pre-booking?')) {
                return;
            }

            fetch('ajax_update_prebooking_status.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    id: id,
                    status: 'confirmed'
                })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    alert('✅ Pre-booking confirmed successfully!');
                    location.reload();
                } else {
                    alert('❌ ' + (data.message || 'Failed to confirm'));
                }
            })
            .catch(err => {
                console.error(err);
                alert('❌ An error occurred. Please try again.');
            });
        }

        function rejectBooking(id) {
            const reason = prompt('Enter reason for rejection (optional):');
            if (reason === null) return;

            fetch('ajax_update_prebooking_status.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    id: id,
                    status: 'cancelled',
                    reason: reason
                })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    alert('✅ Pre-booking rejected successfully!');
                    location.reload();
                } else {
                    alert('❌ ' + (data.message || 'Failed to reject'));
                }
            })
            .catch(err => {
                console.error(err);
                alert('❌ An error occurred. Please try again.');
            });
        }
    </script>
</body>
</html>
