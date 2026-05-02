<?php
require_once '../db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$refundId = $_POST['refund_id'] ?? null;
$reference = $_POST['reference'] ?? null;
$completionDate = $_POST['completion_date'] ?? date('Y-m-d');
$notes = $_POST['notes'] ?? '';

if (!$refundId || !$reference) {
    echo json_encode(['success' => false, 'message' => 'Refund ID and transaction reference are required']);
    exit;
}

try {
    // Check if order_refunds table exists
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'order_refunds'");
    if ($tableCheck->rowCount() === 0) {
        echo json_encode(['success' => false, 'message' => 'Refunds table does not exist. Please run database upgrade script.']);
        exit;
    }

    $pdo->beginTransaction();

    // Check if refund exists and is approved/processing
    $checkQuery = "SELECT * FROM order_refunds WHERE id = ?";
    $checkStmt = $pdo->prepare($checkQuery);
    $checkStmt->execute([$refundId]);
    $refund = $checkStmt->fetch(PDO::FETCH_ASSOC);

    if (!$refund) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Refund not found']);
        exit;
    }

    if ($refund['status'] !== 'approved' && $refund['status'] !== 'processing') {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Refund is not in processable state']);
        exit;
    }

    // Update refund status to completed
    $updateQuery = "UPDATE order_refunds SET 
        status = 'completed',
        transaction_reference = ?,
        completed_at = ?,
        updated_at = CURRENT_TIMESTAMP
    WHERE id = ?";
    
    $updateStmt = $pdo->prepare($updateQuery);
    $updateStmt->execute([$reference, $completionDate, $refundId]);

    // Update order payment status to refunded
    try {
        $orderUpdateQuery = "UPDATE orders SET 
            payment_status = 'refunded',
            updated_at = CURRENT_TIMESTAMP
        WHERE id = ?";
        $orderUpdateStmt = $pdo->prepare($orderUpdateQuery);
        $orderUpdateStmt->execute([$refund['order_id']]);
    } catch (PDOException $e) {
        // Continue without error
    }

    // Add note to order_notes table (if exists)
    try {
        $noteQuery = "INSERT INTO order_notes 
            (order_id, note_type, note, created_by, created_at) 
            VALUES (?, 'internal', ?, 'admin', CURRENT_TIMESTAMP)";
        $noteStmt = $pdo->prepare($noteQuery);
        $noteText = "Refund completed. Amount: ₹" . number_format($refund['refund_amount'], 2) . ". Reference: " . $reference;
        if ($notes) {
            $noteText .= ". Notes: " . $notes;
        }
        $noteStmt->execute([$refund['order_id'], $noteText]);
    } catch (PDOException $e) {
        // Table might not exist yet - continue without error
    }

    // Add timeline entry (if table exists)
    try {
        $timelineQuery = "INSERT INTO order_timeline 
            (order_id, event_type, title, description, created_by, created_at) 
            VALUES (?, 'refund', 'Refund Completed', ?, 'admin', CURRENT_TIMESTAMP)";
        $timelineStmt = $pdo->prepare($timelineQuery);
        $timelineDesc = "Refund successfully completed. Amount: ₹" . number_format($refund['refund_amount'], 2) . ". Reference: " . $reference;
        if ($notes) {
            $timelineDesc .= ". " . $notes;
        }
        $timelineStmt->execute([$refund['order_id'], $timelineDesc]);
    } catch (PDOException $e) {
        // Table might not exist yet - continue without error
    }

    // Update payment transaction to completed (if table exists)
    try {
        $transactionQuery = "UPDATE payment_transactions SET 
            status = 'success',
            transaction_reference = ?,
            updated_at = CURRENT_TIMESTAMP
        WHERE order_id = ? AND transaction_type = 'refund' AND status = 'processing'";
        $transactionStmt = $pdo->prepare($transactionQuery);
        $transactionStmt->execute([$reference, $refund['order_id']]);
    } catch (PDOException $e) {
        // Table might not exist yet - continue without error
    }

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Refund marked as completed successfully'
    ]);

} catch (PDOException $e) {
    $pdo->rollBack();
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
