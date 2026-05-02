<?php
require_once '../db.php';

header('Content-Type: application/json');

$shipmentId = $_GET['shipment_id'] ?? null;

if (!$shipmentId) {
    echo json_encode(['success' => false, 'message' => 'Shipment ID is required']);
    exit;
}

try {
    // Check if tracking table exists
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'order_shipment_tracking'");
    
    if ($tableCheck->rowCount() === 0) {
        // Return basic info without detailed tracking
        echo json_encode([
            'success' => true,
            'tracking' => [],
            'message' => 'No tracking history available'
        ]);
        exit;
    }

    // Fetch tracking events
    $query = "SELECT * FROM order_shipment_tracking 
              WHERE shipment_id = ? 
              ORDER BY timestamp DESC";
    
    $stmt = $pdo->prepare($query);
    $stmt->execute([$shipmentId]);
    $tracking = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'tracking' => $tracking
    ]);

} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
