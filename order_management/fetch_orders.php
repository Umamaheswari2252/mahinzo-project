<?php
// fetch_orders.php - Fetch orders data for order master list
header('Content-Type: application/json');

// Include database connection
require_once '../db.php';

try {
    if (!isset($pdo)) {
        throw new PDOException('Database connection not available');
    }
    
    // Fetch all orders with customer and payment information
    $query = "SELECT 
                o.id,
                o.order_number,
                o.customer_name,
                o.customer_phone,
                o.customer_email,
                o.address,
                o.total_amount,
                o.payment_method,
                o.payment_status,
                o.order_status,
                o.priority,
                o.created_at,
                o.updated_at,
                o.shop_name,
                o.delivery_staff_name,
                o.is_cod,
                o.expected_delivery_date,
                o.invoice_number
              FROM orders o
              ORDER BY o.created_at DESC";
    
    $stmt = $pdo->query($query);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Calculate statistics
    $stats = [
        'total' => count($orders),
        'pending' => 0,
        'confirmed' => 0,
        'processing' => 0,
        'packed' => 0,
        'shipped' => 0,
        'out_for_delivery' => 0,
        'delivered' => 0,
        'cancelled' => 0,
        'returned' => 0
    ];
    
    foreach ($orders as $order) {
        $status = strtolower($order['order_status']);
        if ($status === 'packed' || $status === 'out_for_delivery') {
            $stats['shipped']++;
        } elseif (isset($stats[$status])) {
            $stats[$status]++;
        }
    }
    
    // Return success response
    echo json_encode([
        'success' => true,
        'orders' => $orders,
        'stats' => $stats,
        'message' => 'Orders loaded successfully'
    ]);
    
} catch (PDOException $e) {
    // Return error response
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage(),
        'orders' => [],
        'stats' => [
            'total' => 0,
            'pending' => 0,
            'confirmed' => 0,
            'processing' => 0,
            'packed' => 0,
            'shipped' => 0,
            'out_for_delivery' => 0,
            'delivered' => 0,
            'cancelled' => 0,
            'returned' => 0
        ]
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage(),
        'orders' => [],
        'stats' => []
    ]);
}

?>
