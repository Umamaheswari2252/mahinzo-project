<?php
require_once '../db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$shipmentId = $_POST['shipment_id'] ?? null;
$status = $_POST['status'] ?? null;
$location = $_POST['location'] ?? '';
$remarks = $_POST['remarks'] ?? '';

if (!$shipmentId || !$status) {
    echo json_encode(['success' => false, 'message' => 'Shipment ID and status are required']);
    exit;
}

try {
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'order_shipments'");
    if ($tableCheck->rowCount() === 0) {
        echo json_encode(['success' => false, 'message' => 'Shipments table does not exist']);
        exit;
    }

    $pdo->beginTransaction();

    // Get shipment info
    $shipmentQuery = "SELECT * FROM order_shipments WHERE id = ?";
    $shipmentStmt = $pdo->prepare($shipmentQuery);
    $shipmentStmt->execute([$shipmentId]);
    $shipment = $shipmentStmt->fetch(PDO::FETCH_ASSOC);

    if (!$shipment) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Shipment not found']);
        exit;
    }

    // Map status to proper format
    $statusMap = [
        'picked' => 'Picked',
        'in-transit' => 'In Transit',
        'out-for-delivery' => 'Out for Delivery',
        'delivered' => 'Delivered',
        'failed' => 'Failed',
        'returned' => 'RTO'
    ];
    
    $newStatus = $statusMap[$status] ?? ucfirst($status);

    // Update shipment status
    $updateQuery = "UPDATE order_shipments SET 
        shipment_status = ?,
        current_location = ?,
        updated_at = CURRENT_TIMESTAMP";
    
    $params = [$newStatus, $location];

    // Set delivery date if delivered
    if ($status === 'delivered') {
        $updateQuery .= ", delivered_at = CURRENT_TIMESTAMP";
    }

    $updateQuery .= " WHERE id = ?";
    $params[] = $shipmentId;

    $updateStmt = $pdo->prepare($updateQuery);
    $updateStmt->execute($params);

    // Update order status based on shipment status
    $orderStatus = null;
    switch ($status) {
        case 'picked':
        case 'in-transit':
            $orderStatus = 'Shipped';
            break;
        case 'out-for-delivery':
            $orderStatus = 'Out for Delivery';
            break;
        case 'delivered':
            $orderStatus = 'Delivered';
            break;
        case 'failed':
            $orderStatus = 'Delivery Failed';
            break;
        case 'returned':
            $orderStatus = 'Returned (RTO)';
            break;
    }

    if ($orderStatus) {
        $orderUpdateQuery = "UPDATE orders SET 
            order_status = ?,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = ?";
        $orderUpdateStmt = $pdo->prepare($orderUpdateQuery);
        $orderUpdateStmt->execute([$orderStatus, $shipment['order_id']]);
    }

    // Add tracking event
    try {
        $trackingQuery = "INSERT INTO order_shipment_tracking 
            (shipment_id, status, location, timestamp, remarks) 
            VALUES (?, ?, ?, CURRENT_TIMESTAMP, ?)";
        $trackingStmt = $pdo->prepare($trackingQuery);
        $trackingStmt->execute([$shipmentId, $newStatus, $location, $remarks]);
    } catch (PDOException $e) {
        // Table might not exist, continue
    }

    // Handle POD file upload
    if (isset($_FILES['pod_file']) && $_FILES['pod_file']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = '../uploads/pod/';
        if (!file_exists($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }

        $fileName = 'POD_' . $shipmentId . '_' . time() . '_' . basename($_FILES['pod_file']['name']);
        $targetPath = $uploadDir . $fileName;

        if (move_uploaded_file($_FILES['pod_file']['tmp_name'], $targetPath)) {
            $podUpdateQuery = "UPDATE order_shipments SET proof_of_delivery = ? WHERE id = ?";
            $podStmt = $pdo->prepare($podUpdateQuery);
            $podStmt->execute([$fileName, $shipmentId]);
        }
    }

    // Add note
    try {
        $noteQuery = "INSERT INTO order_notes 
            (order_id, note_type, note, created_by, created_at) 
            VALUES (?, 'internal', ?, 'admin', CURRENT_TIMESTAMP)";
        $noteStmt = $pdo->prepare($noteQuery);
        $noteText = "Shipment tracking updated: " . $newStatus . ". Location: " . $location;
        if ($remarks) {
            $noteText .= ". " . $remarks;
        }
        $noteStmt->execute([$shipment['order_id'], $noteText]);
    } catch (PDOException $e) {
        // Continue
    }

    // Add timeline
    try {
        $timelineQuery = "INSERT INTO order_timeline 
            (order_id, event_type, title, description, created_by, created_at) 
            VALUES (?, 'shipment', ?, ?, 'admin', CURRENT_TIMESTAMP)";
        $timelineStmt = $pdo->prepare($timelineQuery);
        $timelineTitle = 'Shipment Status: ' . $newStatus;
        $timelineStmt->execute([$shipment['order_id'], $timelineTitle, $noteText]);
    } catch (PDOException $e) {
        // Continue
    }

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Tracking status updated successfully'
    ]);

} catch (PDOException $e) {
    $pdo->rollBack();
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
