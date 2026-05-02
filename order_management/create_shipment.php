<?php
require_once '../db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$orderId = $_POST['order_id'] ?? null;
$courierPartner = $_POST['courier_partner'] ?? null;
$weight = $_POST['weight'] ?? 0;
$shippingMethod = $_POST['shipping_method'] ?? 'standard';
$pickupDate = $_POST['pickup_date'] ?? null;
$notes = $_POST['notes'] ?? '';

if (!$orderId || !$courierPartner) {
    echo json_encode(['success' => false, 'message' => 'Order ID and Courier Partner are required']);
    exit;
}

try {
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'order_shipments'");
    if ($tableCheck->rowCount() === 0) {
        echo json_encode(['success' => false, 'message' => 'Shipments table does not exist']);
        exit;
    }

    $pdo->beginTransaction();

    // Check if order exists
    $orderQuery = "SELECT * FROM orders WHERE id = ?";
    $orderStmt = $pdo->prepare($orderQuery);
    $orderStmt->execute([$orderId]);
    $order = $orderStmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Order not found']);
        exit;
    }

    // Check if shipment already exists
    $checkQuery = "SELECT * FROM order_shipments WHERE order_id = ? AND shipment_status NOT IN ('Cancelled', 'RTO')";
    $checkStmt = $pdo->prepare($checkQuery);
    $checkStmt->execute([$orderId]);
    
    if ($checkStmt->rowCount() > 0) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Shipment already exists for this order']);
        exit;
    }

    // Generate AWB number (simulated)
    $awbNumber = strtoupper($courierPartner) . date('Ymd') . str_pad(rand(1, 999999), 6, '0', STR_PAD_LEFT);
    $trackingId = 'TRK' . date('Ymd') . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);

    // Insert shipment
    $shipmentQuery = "INSERT INTO order_shipments 
        (order_id, courier_partner, awb_number, tracking_id, shipment_status, 
        weight_kg, shipping_method, pickup_scheduled_at, estimated_delivery_date, 
        shipment_notes, created_at, updated_at) 
        VALUES (?, ?, ?, ?, 'Created', ?, ?, ?, DATE_ADD(?, INTERVAL 3 DAY), ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)";
    
    $shipmentStmt = $pdo->prepare($shipmentQuery);
    $shipmentStmt->execute([
        $orderId,
        $courierPartner,
        $awbNumber,
        $trackingId,
        $weight,
        $shippingMethod,
        $pickupDate,
        $pickupDate,
        $notes
    ]);

    $shipmentId = $pdo->lastInsertId();

    // Update order status
    $updateOrder = "UPDATE orders SET 
        order_status = 'Shipped',
        updated_at = CURRENT_TIMESTAMP
    WHERE id = ?";
    $updateStmt = $pdo->prepare($updateOrder);
    $updateStmt->execute([$orderId]);

    // Add initial tracking event
    try {
        $trackingQuery = "INSERT INTO order_shipment_tracking 
            (shipment_id, status, location, timestamp, remarks) 
            VALUES (?, 'Shipment Created', 'Warehouse', CURRENT_TIMESTAMP, ?)";
        $trackingStmt = $pdo->prepare($trackingQuery);
        $trackingStmt->execute([$shipmentId, 'Shipment created and ready for pickup']);
    } catch (PDOException $e) {
        // Table might not exist, continue
    }

    // Add note
    try {
        $noteQuery = "INSERT INTO order_notes 
            (order_id, note_type, note, created_by, created_at) 
            VALUES (?, 'internal', ?, 'admin', CURRENT_TIMESTAMP)";
        $noteStmt = $pdo->prepare($noteQuery);
        $noteText = "Shipment created with " . $courierPartner . ". AWB: " . $awbNumber;
        $noteStmt->execute([$orderId, $noteText]);
    } catch (PDOException $e) {
        // Continue
    }

    // Add timeline
    try {
        $timelineQuery = "INSERT INTO order_timeline 
            (order_id, event_type, title, description, created_by, created_at) 
            VALUES (?, 'shipment', 'Shipment Created', ?, 'admin', CURRENT_TIMESTAMP)";
        $timelineStmt = $pdo->prepare($timelineQuery);
        $timelineStmt->execute([$orderId, $noteText]);
    } catch (PDOException $e) {
        // Continue
    }

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Shipment created successfully',
        'awb_number' => $awbNumber,
        'tracking_id' => $trackingId
    ]);

} catch (PDOException $e) {
    $pdo->rollBack();
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
