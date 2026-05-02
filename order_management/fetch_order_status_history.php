<?php
// fetch_order_status_history.php - Fetch order status history
header('Content-Type: application/json');

// Include database connection
require_once '../db.php';

// Get order ID from request
$orderId = isset($_GET['order_id']) ? intval($_GET['order_id']) : 0;

if ($orderId <= 0) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid order ID'
    ]);
    exit;
}

try {
    if (!isset($pdo)) {
        throw new PDOException('Database connection not available');
    }
    
    // Fetch status history (if table exists)
    try {
        $historyQuery = "SELECT * FROM order_status_history 
                        WHERE order_id = :order_id 
                        ORDER BY created_at DESC";
        $historyStmt = $pdo->prepare($historyQuery);
        $historyStmt->execute(['order_id' => $orderId]);
        $history = $historyStmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'success' => true,
            'history' => $history,
            'message' => 'History loaded successfully'
        ]);
    } catch (PDOException $e) {
        // Table might not exist yet
        echo json_encode([
            'success' => false,
            'message' => 'Status history table not found. Please run the database upgrade script.',
            'history' => []
        ]);
    }
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage(),
        'history' => []
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage(),
        'history' => []
    ]);
}

?>
