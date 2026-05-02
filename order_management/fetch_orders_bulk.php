<?php
header('Content-Type: application/json');
require_once '../db.php';

try {
    $conn = getConnection();
    
    $status = $_GET['status'] ?? '';
    $dateFrom = $_GET['date_from'] ?? '';
    $dateTo = $_GET['date_to'] ?? '';
    
    $sql = "SELECT id, customer_name, total_amount, order_status, created_at FROM orders WHERE 1=1";
    $params = [];
    
    if ($status) {
        $sql .= " AND order_status = ?";
        $params[] = $status;
    }
    
    if ($dateFrom) {
        $sql .= " AND DATE(created_at) >= ?";
        $params[] = $dateFrom;
    }
    
    if ($dateTo) {
        $sql .= " AND DATE(created_at) <= ?";
        $params[] = $dateTo;
    }
    
    $sql .= " ORDER BY created_at DESC LIMIT 500";
    
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Format order numbers
    foreach ($orders as &$order) {
        $order['order_number'] = generate_order_number($order['id'], $order['created_at']);
    }
    unset($order); // Break reference
    
    echo json_encode([
        'success' => true,
        'orders' => $orders
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
