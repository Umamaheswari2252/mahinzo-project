<?php
header('Content-Type: application/json');
require_once '../db.php';

try {
    if (!isset($pdo)) {
        throw new PDOException('Database connection not available');
    }
    $conn = $pdo;
    
    $type = $_POST['type'] ?? 'daily';
    $dateFrom = $_POST['date_from'] ?? date('Y-m-d');
    $dateTo = $_POST['date_to'] ?? date('Y-m-d');
    $sections = json_decode($_POST['sections'] ?? '[]', true);
    
    $startDate = $dateFrom . ' 00:00:00';
    $endDate = $dateTo . ' 23:59:59';
    
    // Check if orders table exists
    $checkTable = $conn->query("SHOW TABLES LIKE 'orders'");
    if ($checkTable->rowCount() === 0) {
        echo json_encode([
            'success' => true,
            'report' => getEmptyReport()
        ]);
        exit;
    }
    
    $report = [];
    
    switch ($type) {
        case 'daily':
            $report = generateDailyReport($conn, $startDate, $endDate);
            break;
        case 'monthly':
            $report = generateMonthlyReport($conn, $startDate, $endDate);
            break;
        case 'tax':
            $report = generateTaxReport($conn, $startDate, $endDate);
            break;
        case 'custom':
            $report = generateCustomReport($conn, $startDate, $endDate, $sections);
            break;
    }
    
    echo json_encode([
        'success' => true,
        'report' => $report
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error generating report: ' . $e->getMessage()
    ]);
}

function generateDailyReport($conn, $startDate, $endDate) {
    $sql = "SELECT 
                COUNT(*) as total_orders,
                SUM(total_amount) as total_revenue,
                AVG(total_amount) as avg_order,
                SUM(CASE WHEN payment_method = 'COD' THEN 1 ELSE 0 END) as cod_orders,
                SUM(CASE WHEN payment_method = 'online' THEN 1 ELSE 0 END) as online_orders,
                SUM(CASE WHEN order_status = 'delivered' THEN 1 ELSE 0 END) as delivered_orders,
                SUM(CASE WHEN order_status = 'pending' THEN 1 ELSE 0 END) as pending_orders,
                SUM(CASE WHEN order_status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_orders
            FROM orders
            WHERE created_at BETWEEN ? AND ?";
    
    $stmt = $conn->prepare($sql);
    $stmt->execute([$startDate, $endDate]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    return [
        'type' => 'daily',
        'period' => date('d M Y', strtotime($startDate)),
        'total_orders' => intval($result['total_orders']),
        'total_revenue' => floatval($result['total_revenue']),
        'avg_order' => floatval($result['avg_order']),
        'cod_orders' => intval($result['cod_orders']),
        'online_orders' => intval($result['online_orders']),
        'delivered_orders' => intval($result['delivered_orders']),
        'pending_orders' => intval($result['pending_orders']),
        'cancelled_orders' => intval($result['cancelled_orders'])
    ];
}

function generateMonthlyReport($conn, $startDate, $endDate) {
    $sql = "SELECT 
                COUNT(*) as total_orders,
                SUM(total_amount) as total_revenue,
                AVG(total_amount) as avg_order,
                COUNT(DISTINCT customer_email) as unique_customers,
                SUM(CASE WHEN order_status = 'delivered' THEN total_amount ELSE 0 END) as delivered_revenue
            FROM orders
            WHERE created_at BETWEEN ? AND ?";
    
    $stmt = $conn->prepare($sql);
    $stmt->execute([$startDate, $endDate]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Get daily breakdown
    $dailySql = "SELECT 
                    DATE(created_at) as date,
                    COUNT(*) as orders,
                    SUM(total_amount) as revenue
                 FROM orders
                 WHERE created_at BETWEEN ? AND ?
                 GROUP BY DATE(created_at)
                 ORDER BY date";
    
    $dailyStmt = $conn->prepare($dailySql);
    $dailyStmt->execute([$startDate, $endDate]);
    $dailyData = $dailyStmt->fetchAll(PDO::FETCH_ASSOC);
    
    return [
        'type' => 'monthly',
        'period' => date('M Y', strtotime($startDate)) . ' - ' . date('M Y', strtotime($endDate)),
        'total_orders' => intval($result['total_orders']),
        'total_revenue' => floatval($result['total_revenue']),
        'avg_order' => floatval($result['avg_order']),
        'unique_customers' => intval($result['unique_customers']),
        'delivered_revenue' => floatval($result['delivered_revenue']),
        'daily_breakdown' => $dailyData
    ];
}

function generateTaxReport($conn, $startDate, $endDate) {
    // Assuming 18% GST (9% CGST + 9% SGST)
    $sql = "SELECT 
                COUNT(*) as total_orders,
                SUM(total_amount) as total_revenue,
                SUM(tax_amount) as total_tax,
                SUM(subtotal) as taxable_amount
            FROM orders
            WHERE created_at BETWEEN ? AND ?";
    
    $stmt = $conn->prepare($sql);
    $stmt->execute([$startDate, $endDate]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $totalTax = floatval($result['total_tax']);
    $cgst = $totalTax / 2;
    $sgst = $totalTax / 2;
    
    // Tax rate-wise breakdown (if available)
    $taxBreakdownSql = "SELECT 
                            ROUND(tax_amount / subtotal * 100, 0) as tax_rate,
                            COUNT(*) as count,
                            SUM(tax_amount) as tax,
                            SUM(subtotal) as taxable
                        FROM orders
                        WHERE created_at BETWEEN ? AND ?
                        AND subtotal > 0
                        GROUP BY ROUND(tax_amount / subtotal * 100, 0)";
    
    $taxStmt = $conn->prepare($taxBreakdownSql);
    $taxStmt->execute([$startDate, $endDate]);
    $taxBreakdown = $taxStmt->fetchAll(PDO::FETCH_ASSOC);
    
    return [
        'type' => 'tax',
        'period' => date('d M Y', strtotime($startDate)) . ' - ' . date('d M Y', strtotime($endDate)),
        'total_orders' => intval($result['total_orders']),
        'total_revenue' => floatval($result['total_revenue']),
        'taxable_amount' => floatval($result['taxable_amount']),
        'tax_amount' => $totalTax,
        'cgst' => $cgst,
        'sgst' => $sgst,
        'tax_breakdown' => $taxBreakdown
    ];
}

function generateCustomReport($conn, $startDate, $endDate, $sections) {
    $report = [
        'type' => 'custom',
        'period' => date('d M Y', strtotime($startDate)) . ' - ' . date('d M Y', strtotime($endDate)),
        'total_orders' => 0,
        'total_revenue' => 0,
        'avg_order' => 0
    ];
    
    // Base stats
    $baseSql = "SELECT 
                    COUNT(*) as total_orders,
                    SUM(total_amount) as total_revenue,
                    AVG(total_amount) as avg_order
                FROM orders
                WHERE created_at BETWEEN ? AND ?";
    
    $stmt = $conn->prepare($baseSql);
    $stmt->execute([$startDate, $endDate]);
    $base = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $report['total_orders'] = intval($base['total_orders']);
    $report['total_revenue'] = floatval($base['total_revenue']);
    $report['avg_order'] = floatval($base['avg_order']);
    
    // Add selected sections
    if (in_array('orders', $sections)) {
        $ordersSql = "SELECT order_status, COUNT(*) as count 
                      FROM orders 
                      WHERE created_at BETWEEN ? AND ?
                      GROUP BY order_status";
        $ordersStmt = $conn->prepare($ordersSql);
        $ordersStmt->execute([$startDate, $endDate]);
        $report['orders_by_status'] = $ordersStmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    if (in_array('payments', $sections)) {
        $paymentsSql = "SELECT payment_method, COUNT(*) as count, SUM(total_amount) as amount
                        FROM orders 
                        WHERE created_at BETWEEN ? AND ?
                        GROUP BY payment_method";
        $paymentsStmt = $conn->prepare($paymentsSql);
        $paymentsStmt->execute([$startDate, $endDate]);
        $report['payments_breakdown'] = $paymentsStmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    if (in_array('products', $sections)) {
        // Check if order_items exists
        $checkItems = $conn->query("SHOW TABLES LIKE 'order_items'");
        if ($checkItems->rowCount() > 0) {
            $productsSql = "SELECT oi.product_name, COUNT(*) as count, SUM(oi.quantity) as qty
                           FROM order_items oi
                           INNER JOIN orders o ON oi.order_id = o.id
                           WHERE o.created_at BETWEEN ? AND ?
                           GROUP BY oi.product_name
                           ORDER BY count DESC
                           LIMIT 10";
            $productsStmt = $conn->prepare($productsSql);
            $productsStmt->execute([$startDate, $endDate]);
            $report['top_products'] = $productsStmt->fetchAll(PDO::FETCH_ASSOC);
        }
    }
    
    return $report;
}

function getEmptyReport() {
    return [
        'total_orders' => 0,
        'total_revenue' => 0,
        'avg_order' => 0
    ];
}
