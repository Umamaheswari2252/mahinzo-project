<?php
require_once '../db.php';

header('Content-Type: application/json');

try {
    // Fetch orders that are ready for delivery but not assigned
    $query = "SELECT 
        o.id,
        o.order_number,
        o.customer_name,
        o.customer_phone,
        o.address,
        o.total_amount,
        o.order_status,
        o.payment_method,
        o.payment_status,
        o.delivery_status,
        o.created_at
    FROM orders o
    LEFT JOIN order_assignments oa ON o.id = oa.order_id AND oa.is_active = 1
    WHERE LOWER(REPLACE(COALESCE(o.order_status, ''), ' ', '_')) IN ('packed', 'ready_for_delivery', 'assigned_for_delivery')
      AND COALESCE(o.delivery_status, 'Pending') NOT IN ('Delivered', 'Returned')
      AND oa.id IS NULL
    ORDER BY o.created_at ASC";

    $stmt = $pdo->query($query);
    $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($orders as &$order) {
        $order['order_number'] = mhnz_resolve_order_number(
            (int) ($order['id'] ?? 0),
            $order['created_at'] ?? null,
            $order['order_number'] ?? null
        );
    }
    unset($order);

    echo json_encode([
        'success' => true,
        'orders' => $orders,
        'count' => count($orders)
    ]);

} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
