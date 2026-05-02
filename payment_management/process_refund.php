<?php
require_once '../db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$refundId = $_POST['refund_id'] ?? null;
$action = $_POST['action'] ?? null; // 'approved' or 'rejected'
$amount = $_POST['amount'] ?? null;
$method = $_POST['method'] ?? null;
$notes = $_POST['notes'] ?? '';
$remarks = $_POST['remarks'] ?? '';

if (!$refundId || !$action) {
    echo json_encode(['success' => false, 'message' => 'Refund ID and action are required']);
    exit;
}

if ($action !== 'approved' && $action !== 'rejected') {
    echo json_encode(['success' => false, 'message' => 'Invalid action']);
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

    // Check if refund exists and is pending
    $checkQuery = "SELECT * FROM order_refunds WHERE id = ?";
    $checkStmt = $pdo->prepare($checkQuery);
    $checkStmt->execute([$refundId]);
    $refund = $checkStmt->fetch(PDO::FETCH_ASSOC);

    if (!$refund) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Refund not found']);
        exit;
    }

    if ($refund['status'] !== 'pending') {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Refund has already been processed']);
        exit;
    }

    // Update refund status
    $newStatus = $action;
    if ($action === 'approved') {
        $newStatus = 'processing'; // Move to processing after approval
    }

    $updateQuery = "UPDATE order_refunds SET 
        status = ?,
        refund_amount = ?,
        refund_method = ?,
        admin_notes = ?,
        processed_by = 'admin',
        processed_at = CURRENT_TIMESTAMP,
        updated_at = CURRENT_TIMESTAMP
    WHERE id = ?";
    
    $updateStmt = $pdo->prepare($updateQuery);
    $updateStmt->execute([
        $newStatus,
        $amount,
        $method,
        $notes,
        $refundId
    ]);

    // Add note to order_notes table (if exists)
    try {
        $noteQuery = "INSERT INTO order_notes 
            (order_id, note_type, note, created_by, created_at) 
            VALUES (?, 'internal', ?, 'admin', CURRENT_TIMESTAMP)";
        $noteStmt = $pdo->prepare($noteQuery);
        $noteText = "Refund " . ($action === 'approved' ? 'approved' : 'rejected') . ". Amount: ₹" . number_format($amount, 2);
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
            VALUES (?, 'refund', ?, ?, 'admin', CURRENT_TIMESTAMP)";
        $timelineStmt = $pdo->prepare($timelineQuery);
        $timelineTitle = $action === 'approved' ? 'Refund Approved' : 'Refund Rejected';
        $timelineDesc = "Refund request " . ($action === 'approved' ? 'approved' : 'rejected') . ". Amount: ₹" . number_format($amount, 2);
        if ($notes) {
            $timelineDesc .= ". " . $notes;
        }
        $timelineStmt->execute([$refund['order_id'], $timelineTitle, $timelineDesc]);
    } catch (PDOException $e) {
        // Table might not exist yet - continue without error
    }

    // If approved, create payment transaction entry (if table exists)
    if ($action === 'approved') {
        try {
            $transactionQuery = "INSERT INTO payment_transactions 
                (order_id, transaction_type, payment_method, amount, status, notes, created_at) 
                VALUES (?, 'refund', ?, ?, 'processing', ?, CURRENT_TIMESTAMP)";
            $transactionStmt = $pdo->prepare($transactionQuery);
            $transactionStmt->execute([
                $refund['order_id'],
                $method,
                $amount,
                $notes
            ]);
        } catch (PDOException $e) {
            // Table might not exist yet - continue without error
        }
    }

    // If rejected, update order payment status back to original (if needed)
    if ($action === 'rejected') {
        try {
            $orderUpdateQuery = "UPDATE orders SET 
                payment_status = 'paid',
                updated_at = CURRENT_TIMESTAMP
            WHERE id = ?";
            $orderUpdateStmt = $pdo->prepare($orderUpdateQuery);
            $orderUpdateStmt->execute([$refund['order_id']]);
        } catch (PDOException $e) {
            // Continue without error
        }
    }

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Refund ' . ($action === 'approved' ? 'approved' : 'rejected') . ' successfully'
    ]);

} catch (PDOException $e) {
    $pdo->rollBack();
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
