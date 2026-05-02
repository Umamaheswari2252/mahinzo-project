<?php
header('Content-Type: application/json');
require_once '../db.php';

try {
    if (!isset($pdo)) {
        throw new Exception('Database connection not available');
    }
    
    $query = $_GET['query'] ?? '';
    
    if (empty($query)) {
        echo json_encode([
            'success' => false,
            'message' => 'Please provide an order number or email'
        ]);
        exit;
    }
    
    // Check if orders table exists
    $checkTable = $pdo->query("SHOW TABLES LIKE 'orders'");
    if ($checkTable->rowCount() === 0) {
        echo json_encode([
            'success' => false,
            'message' => 'Order system not available'
        ]);
        exit;
    }
    
    // Search by order number, numeric order ID, or email
    if (ctype_digit($query)) {
        $sql = "SELECT * FROM orders 
                WHERE order_number = ? OR customer_email = ? OR id = ?
                ORDER BY created_at DESC
                LIMIT 1";
        $params = [$query, $query, (int) $query];
    } else {
        $sql = "SELECT * FROM orders 
                WHERE order_number = ? OR customer_email = ?
                ORDER BY created_at DESC
                LIMIT 1";
        $params = [$query, $query];
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$order) {
        echo json_encode([
            'success' => false,
            'message' => 'Order not found. Please check your order number, order ID, or email.'
        ]);
        exit;
    }
    
    // Get order timeline
    $timeline = [];
    $checkTimeline = $pdo->query("SHOW TABLES LIKE 'order_timeline'");
    if ($checkTimeline->rowCount() > 0) {
        $timelineSql = "SELECT * FROM order_timeline 
                       WHERE order_id = ? 
                       ORDER BY created_at ASC";
        $timelineStmt = $pdo->prepare($timelineSql);
        $timelineStmt->execute([$order['id']]);
        $timeline = $timelineStmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // Get shipment info
    $shipment = null;
    $checkShipment = $pdo->query("SHOW TABLES LIKE 'order_shipments'");
    if ($checkShipment->rowCount() > 0) {
        $shipmentSql = "SELECT * FROM order_shipments 
                       WHERE order_id = ? 
                       ORDER BY created_at DESC 
                       LIMIT 1";
        $shipmentStmt = $pdo->prepare($shipmentSql);
        $shipmentStmt->execute([$order['id']]);
        $shipment = $shipmentStmt->fetch(PDO::FETCH_ASSOC);
    }
    
    echo json_encode([
        'success' => true,
        'order' => $order,
        'timeline' => $timeline,
        'shipment' => $shipment
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error tracking order: ' . $e->getMessage()
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error tracking order: ' . $e->getMessage()
    ]);
}
