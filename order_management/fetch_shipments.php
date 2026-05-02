<?php
require_once '../db.php';

header('Content-Type: application/json');

try {
    // Check if order_shipments table exists
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'order_shipments'");
    $tableExists = $tableCheck->rowCount() > 0;

    if (!$tableExists) {
        echo json_encode([
            'success' => true,
            'shipments' => [],
            'stats' => [
                'pending_count' => 0,
                'in_transit_count' => 0,
                'out_delivery_count' => 0,
                'delivered_count' => 0,
                'failed_count' => 0,
                'returned_count' => 0
            ]
        ]);
        exit;
    }

    // Fetch all shipments with order information
    $query = "SELECT 
        s.*,
        o.id as order_id,
        o.created_at as order_created_at,
        o.customer_name,
        o.customer_phone,
        NULL as customer_email,
        o.address as delivery_address
    FROM order_shipments s
    LEFT JOIN orders o ON s.order_id = o.id
    ORDER BY s.created_at DESC";

    $stmt = $pdo->query($query);
    $shipments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Format order numbers
    foreach ($shipments as &$shipment) {
        $shipment['order_number'] = generate_order_number($shipment['order_id'], $shipment['order_created_at']);
    }
    unset($shipment); // Break reference

    // Calculate statistics
    $stats = [
        'pending_count' => 0,
        'in_transit_count' => 0,
        'out_delivery_count' => 0,
        'delivered_count' => 0,
        'failed_count' => 0,
        'returned_count' => 0
    ];

    foreach ($shipments as $shipment) {
        $status = strtolower($shipment['shipment_status']);
        
        switch ($status) {
            case 'pending':
                $stats['pending_count']++;
                break;
            case 'created':
            case 'picked':
            case 'in transit':
                $stats['in_transit_count']++;
                break;
            case 'out for delivery':
                $stats['out_delivery_count']++;
                break;
            case 'delivered':
                $stats['delivered_count']++;
                break;
            case 'failed':
                $stats['failed_count']++;
                break;
            case 'rto':
                $stats['returned_count']++;
                break;
        }
    }

    echo json_encode([
        'success' => true,
        'shipments' => $shipments,
        'stats' => $stats
    ]);

} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
