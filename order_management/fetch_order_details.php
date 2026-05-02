<?php
// Prevent ANY output before JSON
ob_start();
error_reporting(0);
ini_set('display_errors', 0);

// fetch_order_details.php - Fetch complete order details
header('Content-Type: application/json; charset=utf-8');

try {
    // Include database connection
    require_once '../db.php';
    
    // Check if PDO connection exists
    if (!isset($pdo)) {
        throw new Exception('Database connection not available');
    }

    // Get order ID from request
    $orderId = isset($_GET['id']) ? intval($_GET['id']) : 0;

    if ($orderId <= 0) {
        ob_clean();
        echo json_encode([
            'success' => false,
            'message' => 'Invalid order ID'
        ]);
        ob_end_flush();
        exit;
    }
    // Fetch order details
    $orderQuery = "SELECT * FROM orders WHERE id = :order_id LIMIT 1";
    $orderStmt = $pdo->prepare($orderQuery);
    $orderStmt->execute(['order_id' => $orderId]);
    $order = $orderStmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$order) {
        ob_clean();
        echo json_encode([
            'success' => false,
            'message' => 'Order not found'
        ]);
        ob_end_flush();
        exit;
    }
    
    // Fetch order items
    $itemsQuery = "SELECT * FROM order_items WHERE order_id = :order_id ORDER BY id";
    $itemsStmt = $pdo->prepare($itemsQuery);
    $itemsStmt->execute(['order_id' => $orderId]);
    $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Fetch assigned delivery staff from order_assignments table
    try {
        $assignmentQuery = "SELECT oa.delivery_staff_id, oa.delivery_staff_name, ds.phone_primary 
            FROM order_assignments oa
            LEFT JOIN delivery_staff ds ON ds.id = oa.delivery_staff_id
            WHERE oa.order_id = :order_id AND oa.is_active = 1 
            ORDER BY oa.assigned_at DESC LIMIT 1";
        $assignmentStmt = $pdo->prepare($assignmentQuery);
        $assignmentStmt->execute(['order_id' => $orderId]);
        $assignment = $assignmentStmt->fetch(PDO::FETCH_ASSOC);
        if ($assignment) {
            $order['assigned_delivery_staff'] = [
                'id' => $assignment['delivery_staff_id'],
                'name' => $assignment['delivery_staff_name'],
                'phone' => $assignment['phone_primary']
            ];
        }
    } catch (PDOException $e) {
        // Table might not exist, skip
    }
    
    // Fetch order notes (if table exists)
    $notes = [];
    try {
        $notesQuery = "SELECT * FROM order_notes WHERE order_id = :order_id ORDER BY created_at DESC";
        $notesStmt = $pdo->prepare($notesQuery);
        $notesStmt->execute(['order_id' => $orderId]);
        $notes = $notesStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // Table might not exist yet, that's okay
        $notes = [];
    }
    
    // Fetch order timeline/activity (if table exists)
    $timeline = [];
    try {
        $timelineQuery = "SELECT * FROM order_timeline WHERE order_id = :order_id ORDER BY created_at DESC LIMIT 20";
        $timelineStmt = $pdo->prepare($timelineQuery);
        $timelineStmt->execute(['order_id' => $orderId]);
        $timeline = $timelineStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // Table might not exist yet, that's okay
        $timeline = [];
    }
    
    // Return success response
    ob_clean(); // Clear any output buffer before JSON
    echo json_encode([
        'success' => true,
        'order' => $order,
        'items' => $items,
        'notes' => $notes,
        'timeline' => $timeline,
        'message' => 'Order details loaded successfully'
    ]);
    
} catch (PDOException $e) {
    // Return error response
    ob_clean(); // Clear any output buffer before JSON
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
} catch (Exception $e) {
    ob_clean(); // Clear any output buffer before JSON
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}

ob_end_flush(); // End output buffering

