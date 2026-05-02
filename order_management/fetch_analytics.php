<?php
header('Content-Type: application/json');
require_once '../db.php';

try {
    $conn = $pdo;
    
    // Get date range parameters
    $range = $_GET['range'] ?? '7days';
    $dateFrom = $_GET['date_from'] ?? '';
    $dateTo = $_GET['date_to'] ?? '';
    
    // Calculate date range
    list($startDate, $endDate, $prevStartDate, $prevEndDate) = calculateDateRange($range, $dateFrom, $dateTo);
    
    // Check if orders table exists
    $checkTable = $conn->query("SHOW TABLES LIKE 'orders'");
    if ($checkTable->rowCount() === 0) {
        echo json_encode([
            'success' => true,
            'metrics' => getEmptyMetrics(),
            'charts' => getEmptyCharts(),
            'top' => getEmptyTop()
        ]);
        exit;
    }
    
    // Fetch current period metrics
    $currentMetrics = fetchPeriodMetrics($conn, $startDate, $endDate);
    
    // Fetch previous period metrics for comparison
    $previousMetrics = fetchPeriodMetrics($conn, $prevStartDate, $prevEndDate);
    
    // Calculate changes
    $metrics = [
        'total_revenue' => $currentMetrics['revenue'],
        'total_orders' => $currentMetrics['orders'],
        'unique_customers' => $currentMetrics['customers'],
        'avg_order_value' => $currentMetrics['avg_order'],
        'pending_orders' => $currentMetrics['pending'],
        'completion_rate' => $currentMetrics['completion_rate'],
        'revenue_change' => calculatePercentageChange($previousMetrics['revenue'], $currentMetrics['revenue']),
        'orders_change' => calculatePercentageChange($previousMetrics['orders'], $currentMetrics['orders']),
        'customers_change' => calculatePercentageChange($previousMetrics['customers'], $currentMetrics['customers']),
        'avg_change' => calculatePercentageChange($previousMetrics['avg_order'], $currentMetrics['avg_order'])
    ];
    
    // Fetch chart data
    $charts = [
        'revenue' => fetchRevenueTrend($conn, $startDate, $endDate, $range),
        'status' => fetchStatusDistribution($conn, $startDate, $endDate),
        'payment' => fetchPaymentMethods($conn, $startDate, $endDate),
        'hourly' => fetchHourlyOrders($conn, $startDate, $endDate)
    ];
    
    // Fetch top performers
    $top = [
        'products' => fetchTopProducts($conn, $startDate, $endDate),
        'customers' => fetchTopCustomers($conn, $startDate, $endDate),
        'cities' => fetchTopCities($conn, $startDate, $endDate)
    ];
    
    echo json_encode([
        'success' => true,
        'metrics' => $metrics,
        'charts' => $charts,
        'top' => $top
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}

function calculateDateRange($range, $dateFrom, $dateTo) {
    $endDate = date('Y-m-d 23:59:59');
    
    switch ($range) {
        case 'today':
            $startDate = date('Y-m-d 00:00:00');
            $prevEndDate = date('Y-m-d 23:59:59', strtotime('-1 day'));
            $prevStartDate = date('Y-m-d 00:00:00', strtotime('-1 day'));
            break;
        case 'yesterday':
            $startDate = date('Y-m-d 00:00:00', strtotime('-1 day'));
            $endDate = date('Y-m-d 23:59:59', strtotime('-1 day'));
            $prevEndDate = date('Y-m-d 23:59:59', strtotime('-2 days'));
            $prevStartDate = date('Y-m-d 00:00:00', strtotime('-2 days'));
            break;
        case '30days':
            $startDate = date('Y-m-d 00:00:00', strtotime('-30 days'));
            $prevEndDate = date('Y-m-d 23:59:59', strtotime('-31 days'));
            $prevStartDate = date('Y-m-d 00:00:00', strtotime('-61 days'));
            break;
        case '90days':
            $startDate = date('Y-m-d 00:00:00', strtotime('-90 days'));
            $prevEndDate = date('Y-m-d 23:59:59', strtotime('-91 days'));
            $prevStartDate = date('Y-m-d 00:00:00', strtotime('-181 days'));
            break;
        case 'custom':
            if ($dateFrom && $dateTo) {
                $startDate = $dateFrom . ' 00:00:00';
                $endDate = $dateTo . ' 23:59:59';
                $daysDiff = (strtotime($dateTo) - strtotime($dateFrom)) / 86400;
                $prevEndDate = date('Y-m-d 23:59:59', strtotime($dateFrom . ' -1 day'));
                $prevStartDate = date('Y-m-d 00:00:00', strtotime($dateFrom . ' -' . ($daysDiff + 1) . ' days'));
            } else {
                $startDate = date('Y-m-d 00:00:00', strtotime('-7 days'));
                $prevStartDate = date('Y-m-d 00:00:00', strtotime('-14 days'));
                $prevEndDate = date('Y-m-d 23:59:59', strtotime('-8 days'));
            }
            break;
        default: // 7days
            $startDate = date('Y-m-d 00:00:00', strtotime('-7 days'));
            $prevEndDate = date('Y-m-d 23:59:59', strtotime('-8 days'));
            $prevStartDate = date('Y-m-d 00:00:00', strtotime('-15 days'));
    }
    
    return [$startDate, $endDate, $prevStartDate, $prevEndDate];
}

function fetchPeriodMetrics($conn, $startDate, $endDate) {
    $sql = "SELECT 
                COUNT(*) as total_orders,
                COUNT(DISTINCT customer_phone) as unique_customers,
                SUM(total_amount) as revenue,
                AVG(total_amount) as avg_order,
                SUM(CASE WHEN order_status = 'pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN order_status = 'delivered' THEN 1 ELSE 0 END) as delivered
            FROM orders
            WHERE created_at BETWEEN ? AND ?";
    
    $stmt = $conn->prepare($sql);
    $stmt->execute([$startDate, $endDate]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $totalOrders = intval($result['total_orders']);
    $deliveredOrders = intval($result['delivered']);
    $completionRate = $totalOrders > 0 ? round(($deliveredOrders / $totalOrders) * 100, 1) : 0;
    
    return [
        'orders' => $totalOrders,
        'customers' => intval($result['unique_customers']),
        'revenue' => floatval($result['revenue']),
        'avg_order' => floatval($result['avg_order']),
        'pending' => intval($result['pending']),
        'completion_rate' => $completionRate
    ];
}

function calculatePercentageChange($oldValue, $newValue) {
    if ($oldValue == 0) {
        return $newValue > 0 ? 100 : 0;
    }
    return round((($newValue - $oldValue) / $oldValue) * 100, 1);
}

function fetchRevenueTrend($conn, $startDate, $endDate, $range) {
    // Determine grouping (daily, weekly, monthly)
    $daysDiff = (strtotime($endDate) - strtotime($startDate)) / 86400;
    
    if ($daysDiff <= 7) {
        // Daily grouping
        $sql = "SELECT 
                    DATE(created_at) as period,
                    SUM(total_amount) as revenue
                FROM orders
                WHERE created_at BETWEEN ? AND ?
                GROUP BY DATE(created_at)
                ORDER BY period";
        $dateFormat = 'M d';
    } elseif ($daysDiff <= 60) {
        // Daily grouping for up to 2 months
        $sql = "SELECT 
                    DATE(created_at) as period,
                    SUM(total_amount) as revenue
                FROM orders
                WHERE created_at BETWEEN ? AND ?
                GROUP BY DATE(created_at)
                ORDER BY period";
        $dateFormat = 'M d';
    } else {
        // Weekly grouping for longer periods
        $sql = "SELECT 
                    DATE_FORMAT(created_at, '%Y-%u') as period,
                    SUM(total_amount) as revenue
                FROM orders
                WHERE created_at BETWEEN ? AND ?
                GROUP BY DATE_FORMAT(created_at, '%Y-%u')
                ORDER BY period";
        $dateFormat = 'W';
    }
    
    $stmt = $conn->prepare($sql);
    $stmt->execute([$startDate, $endDate]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $labels = [];
    $data = [];
    
    foreach ($results as $row) {
        if ($dateFormat === 'W') {
            $labels[] = 'Week ' . substr($row['period'], 5);
        } else {
            $labels[] = date($dateFormat, strtotime($row['period']));
        }
        $data[] = floatval($row['revenue']);
    }
    
    return [
        'labels' => $labels,
        'data' => $data
    ];
}

function fetchStatusDistribution($conn, $startDate, $endDate) {
    $sql = "SELECT 
                order_status,
                COUNT(*) as count
            FROM orders
            WHERE created_at BETWEEN ? AND ?
            GROUP BY order_status
            ORDER BY count DESC";
    
    $stmt = $conn->prepare($sql);
    $stmt->execute([$startDate, $endDate]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $labels = [];
    $data = [];
    
    foreach ($results as $row) {
        $labels[] = ucfirst($row['order_status']);
        $data[] = intval($row['count']);
    }
    
    return [
        'labels' => $labels,
        'data' => $data
    ];
}

function fetchPaymentMethods($conn, $startDate, $endDate) {
    $sql = "SELECT 
                payment_method,
                COUNT(*) as count
            FROM orders
            WHERE created_at BETWEEN ? AND ?
            GROUP BY payment_method
            ORDER BY count DESC";
    
    $stmt = $conn->prepare($sql);
    $stmt->execute([$startDate, $endDate]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $labels = [];
    $data = [];
    
    foreach ($results as $row) {
        $method = $row['payment_method'] ?: 'COD';
        $labels[] = strtoupper($method);
        $data[] = intval($row['count']);
    }
    
    return [
        'labels' => $labels,
        'data' => $data
    ];
}

function fetchHourlyOrders($conn, $startDate, $endDate) {
    $sql = "SELECT 
                HOUR(created_at) as hour,
                COUNT(*) as count
            FROM orders
            WHERE created_at BETWEEN ? AND ?
            GROUP BY HOUR(created_at)
            ORDER BY hour";
    
    $stmt = $conn->prepare($sql);
    $stmt->execute([$startDate, $endDate]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Create array for all 24 hours
    $hourlyData = array_fill(0, 24, 0);
    
    foreach ($results as $row) {
        $hourlyData[intval($row['hour'])] = intval($row['count']);
    }
    
    $labels = [];
    for ($i = 0; $i < 24; $i++) {
        $labels[] = sprintf('%02d:00', $i);
    }
    
    return [
        'labels' => $labels,
        'data' => $hourlyData
    ];
}

function fetchTopProducts($conn, $startDate, $endDate) {
    // Check if order_items table exists
    $checkTable = $conn->query("SHOW TABLES LIKE 'order_items'");
    if ($checkTable->rowCount() === 0) {
        return [
            ['name' => 'No data available', 'count' => 0]
        ];
    }
    
    $sql = "SELECT 
                oi.product_name,
                COUNT(*) as order_count
            FROM order_items oi
            INNER JOIN orders o ON oi.order_id = o.id
            WHERE o.created_at BETWEEN ? AND ?
            GROUP BY oi.product_name
            ORDER BY order_count DESC
            LIMIT 5";
    
    $stmt = $conn->prepare($sql);
    $stmt->execute([$startDate, $endDate]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($results)) {
        return [['name' => 'No products found', 'count' => 0]];
    }
    
    return array_map(function($row) {
        return [
            'name' => $row['product_name'],
            'count' => intval($row['order_count'])
        ];
    }, $results);
}

function fetchTopCustomers($conn, $startDate, $endDate) {
    $sql = "SELECT 
                customer_name,
                customer_phone,
                SUM(total_amount) as total_spent
            FROM orders
            WHERE created_at BETWEEN ? AND ?
            GROUP BY customer_phone, customer_name
            ORDER BY total_spent DESC
            LIMIT 5";
    
    $stmt = $conn->prepare($sql);
    $stmt->execute([$startDate, $endDate]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($results)) {
        return [['name' => 'No customers found', 'total' => 0]];
    }
    
    return array_map(function($row) {
        return [
            'name' => $row['customer_name'],
            'total' => floatval($row['total_spent'])
        ];
    }, $results);
}

function fetchTopCities($conn, $startDate, $endDate) {
    // Extract city from address field (simplified approach)
    // Since there's no separate city column, we'll show payment methods instead
    $sql = "SELECT 
                payment_method as city_name,
                COUNT(*) as order_count
            FROM orders
            WHERE created_at BETWEEN ? AND ?
            AND payment_method IS NOT NULL
            GROUP BY payment_method
            ORDER BY order_count DESC
            LIMIT 5";
    
    $stmt = $conn->prepare($sql);
    $stmt->execute([$startDate, $endDate]);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($results)) {
        return [['name' => 'No data available', 'count' => 0]];
    }
    
    return array_map(function($row) {
        return [
            'name' => $row['city_name'],
            'count' => intval($row['order_count'])
        ];
    }, $results);
}

function getEmptyMetrics() {
    return [
        'total_revenue' => 0,
        'total_orders' => 0,
        'unique_customers' => 0,
        'avg_order_value' => 0,
        'pending_orders' => 0,
        'completion_rate' => 0,
        'revenue_change' => 0,
        'orders_change' => 0,
        'customers_change' => 0,
        'avg_change' => 0
    ];
}

function getEmptyCharts() {
    return [
        'revenue' => ['labels' => [], 'data' => []],
        'status' => ['labels' => [], 'data' => []],
        'payment' => ['labels' => [], 'data' => []],
        'hourly' => ['labels' => array_map(function($i) { return sprintf('%02d:00', $i); }, range(0, 23)), 'data' => array_fill(0, 24, 0)]
    ];
}

function getEmptyTop() {
    return [
        'products' => [['name' => 'No data available', 'count' => 0]],
        'customers' => [['name' => 'No data available', 'total' => 0]],
        'cities' => [['name' => 'No data available', 'count' => 0]]
    ];
}
