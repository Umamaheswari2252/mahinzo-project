<?php

// Auto-added by path updater
if (!defined('BASE_PATH')) {
    require_once __DIR__ . '/../config.php';
}
require_once __DIR__ . '/../db.php';

// Filters
$search = $_GET['search'] ?? '';
$from   = $_GET['from'] ?? '';
$to     = $_GET['to']   ?? '';

$sql = "SELECT * FROM bills WHERE 1";
$params = [];

// Search Filter
if ($search !== '') {
    $sql .= " AND (bill_no LIKE ? OR customer_name LIKE ? OR customer_phone LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

// Date Range Filter
if ($from !== '' && $to !== '') {
    $sql .= " AND DATE(created_at) BETWEEN ? AND ?";
    $params[] = $from;
    $params[] = $to;
}

$sql .= " ORDER BY created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$bills = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Summary Total
$total_amount = 0;
foreach ($bills as $b) {
    $total_amount += (float)$b['total'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bill History - Mahinzo</title>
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

.container-admin {
    max-width: 1600px;
    margin: 0 auto;
    background: white;
    border-radius: 15px;
    box-shadow: 0 10px 40px rgba(0,0,0,0.2);
    overflow: hidden;
}

.page-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    padding: 25px 30px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    color: white;
}

.page-header h1 {
    font-size: 28px;
    font-weight: 700;
}

.page-header p {
    color: rgba(255,255,255,0.9);
    font-size: 14px;
    margin-top: 5px;
}

.header-actions {
    display: flex;
    gap: 10px;
}

.content {
    padding: 30px;
}

.stats-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 20px;
    margin-bottom: 25px;
}

.stat-card {
    padding: 20px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    gap: 15px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}

.stat-card.green {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
}

.stat-card.blue {
    background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
    color: white;
}

.stat-icon {
    font-size: 32px;
}

.stat-info h3 {
    font-size: 14px;
    opacity: 0.9;
    margin-bottom: 5px;
}

.stat-info p {
    font-size: 24px;
    font-weight: 700;
}

.filter-section {
    background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
    padding: 20px;
    border-radius: 12px;
    border: 2px solid #bfdbfe;
    margin-bottom: 25px;
}

.section-title {
    font-size: 16px;
    font-weight: 700;
    color: #1e293b;
    margin-bottom: 15px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.filter-grid {
    display: grid;
    grid-template-columns: 2fr 1fr 1fr auto;
    gap: 15px;
    align-items: end;
}

.form-group {
    margin-bottom: 0;
}

.form-group label {
    display: block;
    font-size: 13px;
    font-weight: 600;
    color: #4a5568;
    margin-bottom: 6px;
}

.form-group input,
.form-group select,
input[type=text],
input[type=date] {
    width: 100%;
    padding: 10px 12px;
    border-radius: 8px;
    border: 1px solid #cbd5e0;
    font-size: 14px;
    transition: all 0.3s;
    font-family: 'Times New Roman', Times, serif;
}

.form-group input:focus,
input:focus {
    outline: none;
    border-color: #667eea;
    box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
}

table {
    width: 100%;
    border-collapse: collapse;
    margin: 18px 0;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
    border-radius: 10px;
    overflow: hidden;
}

th {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 14px 12px;
    font-weight: 600;
    text-align: left;
    font-size: 13px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

td {
    padding: 12px;
    border-bottom: 1px solid #e2e8f0;
    font-size: 14px;
    color: #2d3748;
}

tbody tr:hover {
    background: #f7fafc;
}

tbody tr:nth-child(even) {
    background: #f8f9ff;
}

tbody tr:nth-child(even):hover {
    background: #eef2ff;
}

tfoot tr {
    background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
    border-top: 2px solid #86efac;
}

tfoot td {
    font-weight: 700;
    font-size: 15px;
    color: #059669;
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
    justify-content: center;
    gap: 8px;
    font-size: 14px;
    font-family: 'Times New Roman', Times, serif;
}

.btn-primary {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
}

.btn-success {
    background: linear-gradient(135deg, #10b981 0%, #059669 100%);
    color: white;
}

.btn-warning {
    background: linear-gradient(135deg, #f59e0b 0%, #d97706 100%);
    color: white;
}

.btn-danger {
    background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
    color: white;
}

.btn-back {
    background: rgba(255,255,255,0.2);
    color: white;
    border: 2px solid rgba(255,255,255,0.3);
}

.btn-back:hover {
    background: rgba(255,255,255,0.3);
    transform: translateX(-3px);
}

.btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(0,0,0,0.3);
}

.btn-action {
    padding: 6px 12px;
    border-radius: 6px;
    font-size: 13px;
    margin-right: 5px;
}

@media (max-width: 1024px) {
    .content {
        padding: 20px;
    }
    
    .filter-grid {
        grid-template-columns: 1fr;
    }
    
    .stats-grid {
        grid-template-columns: 1fr;
    }
    
    table {
        font-size: 12px;
    }
    
    th, td {
        padding: 8px 6px;
    }
    
    .page-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 15px;
    }
    
    /* Mobile table */
    thead {
        display: none;
    }
    
    tbody tr {
        display: block;
        margin-bottom: 15px;
        border: 2px solid #e2e8f0;
        border-radius: 10px;
        padding: 10px;
    }
    
    tbody td {
        display: flex;
        justify-content: space-between;
        padding: 8px 0;
        border: none;
    }
    
    tbody td::before {
        content: attr(data-label);
        font-weight: 700;
        color: #667eea;
    }
}
</style>
</head>
<body>

<div class="container-admin">
    <div class="page-header">
        <div>
            <h1>📋 Bill History</h1>
            <p>View and manage all customer bills</p>
        </div>
        <div class="header-actions">
            <a href="billing.php" class="btn btn-success">+ New Bill</a>
            <a href="<?php echo BASE_PATH; ?>payment_management/dashboard.php" class="btn btn-back">← Back to Dashboard</a>
        </div>
    </div>

    <div class="content">

        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card blue">
                <div class="stat-icon">🧾</div>
                <div class="stat-info">
                    <h3>Total Bills</h3>
                    <p><?= count($bills) ?></p>
                </div>
            </div>
            <div class="stat-card green">
                <div class="stat-icon">💰</div>
                <div class="stat-info">
                    <h3>Total Collection</h3>
                    <p>₹<?= number_format($total_amount, 2) ?></p>
                </div>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-section">
            <div class="section-title">🔍 Search & Filter</div>
            <form method="get">
                <div class="filter-grid">
                    <div class="form-group">
                        <label>Search</label>
                        <input type="text" name="search" placeholder="Bill No / Customer / Phone" value="<?= htmlspecialchars($search) ?>">
                    </div>
                    <div class="form-group">
                        <label>From Date</label>
                        <input type="date" name="from" value="<?= htmlspecialchars($from) ?>">
                    </div>
                    <div class="form-group">
                        <label>To Date</label>
                        <input type="date" name="to" value="<?= htmlspecialchars($to) ?>">
                    </div>
                    <div class="form-group">
                        <label style="visibility: hidden;">.</label>
                        <button type="submit" class="btn btn-primary">Apply Filters</button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Bills Table -->
        <table class="bills-table">
            <thead>
                <tr>
                    <th>Bill No</th>
                    <th>Customer</th>
                    <th>Phone</th>
                    <th>Total</th>
                    <th>Date & Time</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($bills)): ?>
                <tr><td colspan="6" style="text-align:center; color: #94a3b8;">No Bills Found</td></tr>
            <?php endif; ?>

            <?php foreach ($bills as $b): ?>
                <tr>
                    <td data-label="Bill No"><?= htmlspecialchars($b['bill_no']) ?></td>
                    <td data-label="Customer"><?= htmlspecialchars($b['customer_name']) ?></td>
                    <td data-label="Phone"><?= htmlspecialchars($b['customer_phone']) ?></td>
                    <td data-label="Total">₹<?= number_format($b['total'], 2) ?></td>
                    <td data-label="Date"><?= htmlspecialchars($b['created_at']) ?></td>
                    <td data-label="Actions" style="white-space:nowrap;">
                        <a class="btn btn-action btn-primary" href="../order_management/escpos_print.php?bill_id=<?= $b['id'] ?>">🖨 Print</a>
                        <a class="btn btn-action btn-warning" href="billing.php?bill_id=<?= $b['id'] ?>">✏ Edit</a>
                        <a class="btn btn-action btn-danger" 
                           href="delete_bill.php?id=<?= $b['id'] ?>"
                           onclick="return confirm('Delete this bill?')">🗑 Delete</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>

            <?php if (!empty($bills)): ?>
            <tfoot>
                <tr>
                    <td colspan="3" style="text-align:right; font-weight: 700;">Total Collection:</td>
                    <td style="font-weight: 700;">₹<?= number_format($total_amount, 2) ?></td>
                    <td colspan="2"></td>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>

    </div>
</div>

</body>
</html>
