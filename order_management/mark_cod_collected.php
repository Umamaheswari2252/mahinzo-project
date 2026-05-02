<?php
require_once '../db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$orderId = $_POST['order_id'] ?? null;
$collectionDate = $_POST['collection_date'] ?? date('Y-m-d');
$notes = $_POST['notes'] ?? '';

if (!$orderId) {
    echo json_encode(['success' => false, 'message' => 'Order ID is required']);
    exit;
}

try {
    $pdo->beginTransaction();

    // Check if order exists and is COD
    $checkQuery = "SELECT payment_method, cod_collected FROM orders WHERE id = ?";
    $checkStmt = $pdo->prepare($checkQuery);
    $checkStmt->execute([$orderId]);
    $order = $checkStmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Order not found']);
        exit;
    }

    if ($order['payment_method'] !== 'COD') {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'This is not a COD order']);
        exit;
    }

    if ($order['cod_collected']) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'COD already marked as collected']);
        exit;
    }

    // Update order - mark COD as collected
    $updateQuery = "UPDATE orders SET 
        cod_collected = 1,
        cod_collected_at = ?,
        payment_status = 'paid',
        updated_at = CURRENT_TIMESTAMP
    WHERE id = ?";
    
    $updateStmt = $pdo->prepare($updateQuery);
    $updateStmt->execute([$collectionDate, $orderId]);

    // Add note to order_notes table (if exists)
    try {
        $noteQuery = "INSERT INTO order_notes 
            (order_id, note_type, note, created_by, created_at) 
            VALUES (?, 'internal', ?, 'admin', CURRENT_TIMESTAMP)";
        $noteStmt = $pdo->prepare($noteQuery);
        $noteText = "COD amount collected on " . date('d-M-Y', strtotime($collectionDate));
        if ($notes) {
            $noteText .= ". Notes: " . $notes;
        }
        $noteStmt->execute([$orderId, $noteText]);
    } catch (PDOException $e) {
        // Table might not exist yet - continue without error
    }

    // Add timeline entry (if table exists)
    try {
        $timelineQuery = "INSERT INTO order_timeline 
            (order_id, event_type, title, description, created_by, created_at) 
            VALUES (?, 'payment', 'COD Collected', ?, 'admin', CURRENT_TIMESTAMP)";
        $timelineStmt = $pdo->prepare($timelineQuery);
        $timelineDesc = "Cash on Delivery amount collected. Date: " . date('d-M-Y', strtotime($collectionDate));
        if ($notes) {
            $timelineDesc .= ". Notes: " . $notes;
        }
        $timelineStmt->execute([$orderId, $timelineDesc]);
    } catch (PDOException $e) {
        // Table might not exist yet - continue without error
    }

    // Add payment transaction record (if table exists)
    try {
        $transactionQuery = "INSERT INTO payment_transactions 
            (order_id, transaction_type, payment_method, amount, status, transaction_date, notes, created_at) 
            SELECT id, 'collection', 'COD', total_amount, 'success', ?, ?, CURRENT_TIMESTAMP 
            FROM orders WHERE id = ?";
        $transactionStmt = $pdo->prepare($transactionQuery);
        $transactionStmt->execute([$collectionDate, $notes, $orderId]);
    } catch (PDOException $e) {
        // Table might not exist yet - continue without error
    }

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'COD marked as collected successfully'
    ]);

} catch (PDOException $e) {
    $pdo->rollBack();
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
