<?php
header('Content-Type: application/json');
require_once '../db.php';

$query = $_GET['query'] ?? '';

if (empty($query)) {
    echo json_encode(['success' => false, 'message' => 'Query required']);
    exit;
}

try {
    $conn = getConnection();
    
    // Search for customer
    $stmt = $conn->prepare("
        SELECT DISTINCT
            customer_name,
            customer_email,
            customer_phone,
            customer_address,
            MIN(created_at) as first_order_date
        FROM orders
        WHERE customer_name LIKE ? 
           OR customer_email LIKE ?
           OR customer_phone LIKE ?
           OR order_number LIKE ?
        GROUP BY customer_email
        LIMIT 1
    ");
    
    $searchTerm = '%' . $query . '%';
    $stmt->execute([$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
    $customer = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$customer) {
        echo json_encode(['success' => false, 'message' => 'Customer not found']);
        exit;
    }
    
    // Get customer stats
    $statsStmt = $conn->prepare("
        SELECT 
            COUNT(*) as total_orders,
            SUM(total_amount) as total_spent,
            AVG(total_amount) as avg_order_value
        FROM orders
        WHERE customer_email = ?
    ");
    $statsStmt->execute([$customer['customer_email']]);
    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);
    $stats['first_order_date'] = $customer['first_order_date'];
    
    // Get order history
    $ordersStmt = $conn->prepare("
        SELECT 
            id,
            order_number,
            total_amount,
            order_status,
            created_at
        FROM orders
        WHERE customer_email = ?
        ORDER BY created_at DESC
        LIMIT 10
    ");
    $ordersStmt->execute([$customer['customer_email']]);
    $orders = $ordersStmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get communication log if table exists
    $communications = [];
    $tables = $conn->query("SHOW TABLES LIKE 'customer_communications'")->fetchAll();
    if (count($tables) > 0) {
        $commStmt = $conn->prepare("
            SELECT type, message, created_at
            FROM customer_communications
            WHERE customer_email = ?
            ORDER BY created_at DESC
            LIMIT 20
        ");
        $commStmt->execute([$customer['customer_email']]);
        $communications = $commStmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    echo json_encode([
        'success' => true,
        'customer' => $customer,
        'stats' => $stats,
        'orders' => $orders,
        'communications' => $communications
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
