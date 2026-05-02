<?php
header('Content-Type: application/json');
require_once '../db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$orderIds = json_decode($_POST['order_ids'] ?? '[]', true);
$status = $_POST['status'] ?? '';

if (empty($orderIds) || !$status) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit;
}

try {
    $conn = getConnection();
    $conn->beginTransaction();
    
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $sql = "UPDATE orders SET order_status = ? WHERE id IN ($placeholders)";
    
    $params = array_merge([$status], $orderIds);
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    
    $updatedCount = $stmt->rowCount();
    
    // Log status changes in order_status_history table if it exists
    $tables = $conn->query("SHOW TABLES LIKE 'order_status_history'")->fetchAll();
    if (count($tables) > 0) {
        foreach ($orderIds as $orderId) {
            $logStmt = $conn->prepare("
                INSERT INTO order_status_history 
                (order_id, old_status, new_status, changed_by, change_reason, changed_at)
                VALUES (?, 'bulk_update', ?, 1, 'Bulk status update', NOW())
            ");
            $logStmt->execute([$orderId, $status]);
        }
    }
    
    $conn->commit();
    
    echo json_encode([
        'success' => true,
        'updated_count' => $updatedCount,
        'message' => "Successfully updated $updatedCount orders"
    ]);
    
} catch (PDOException $e) {
    $conn->rollBack();
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
