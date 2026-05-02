<?php
require_once '../db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$cancellationId = $_POST['cancellation_id'] ?? null;
$action = $_POST['action'] ?? null; // 'approved' or 'rejected'
$refundAmount = $_POST['refund_amount'] ?? 0;
$notes = $_POST['notes'] ?? '';

if (!$cancellationId || !$action) {
    echo json_encode(['success' => false, 'message' => 'Cancellation ID and action are required']);
    exit;
}

try {
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'order_cancellations'");
    if ($tableCheck->rowCount() === 0) {
        echo json_encode(['success' => false, 'message' => 'Cancellations table does not exist']);
        exit;
    }

    $pdo->beginTransaction();

    // Check if cancellation exists
    $checkQuery = "SELECT * FROM order_cancellations WHERE id = ?";
    $checkStmt = $pdo->prepare($checkQuery);
    $checkStmt->execute([$cancellationId]);
    $cancellation = $checkStmt->fetch(PDO::FETCH_ASSOC);

    if (!$cancellation) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Cancellation not found']);
        exit;
    }

    if ($cancellation['status'] !== 'Pending') {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Cancellation has already been processed']);
        exit;
    }

    // Update cancellation status
    if ($action === 'approved') {
        $newStatus = 'Approved';
        $refundStatus = $refundAmount > 0 ? 'initiated' : 'not_applicable';
        
        $updateQuery = "UPDATE order_cancellations SET 
            status = ?,
            refund_amount = ?,
            refund_status = ?,
            approved_by = 1,
            approved_at = CURRENT_TIMESTAMP,
            admin_notes = ?,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = ?";
        
        $updateStmt = $pdo->prepare($updateQuery);
        $updateStmt->execute([$newStatus, $refundAmount, $refundStatus, $notes, $cancellationId]);
        
        // Update order status to Cancelled
        $orderUpdateQuery = "UPDATE orders SET 
            order_status = 'Cancelled',
            cancellation_reason = ?,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = ?";
        $orderUpdateStmt = $pdo->prepare($orderUpdateQuery);
        $orderUpdateStmt->execute([$cancellation['reason'], $cancellation['order_id']]);
        
        // Create refund entry if applicable
        if ($refundAmount > 0) {
            try {
                $refundQuery = "INSERT INTO order_refunds 
                    (order_id, refund_type, refund_amount, status, reason, reason_category, requested_by, requested_at, customer_note) 
                    VALUES (?, 'Full', ?, 'processing', ?, ?, 1, CURRENT_TIMESTAMP, ?)";
                $refundStmt = $pdo->prepare($refundQuery);
                $refundStmt->execute([
                    $cancellation['order_id'],
                    $refundAmount,
                    $cancellation['reason'],
                    $cancellation['reason_category'],
                    $notes
                ]);
            } catch (PDOException $e) {
                // Continue without error
            }
        }
        
        $message = 'Cancellation approved successfully';
        
    } else {
        $updateQuery = "UPDATE order_cancellations SET 
            status = 'Rejected',
            rejection_reason = ?,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = ?";
        
        $updateStmt = $pdo->prepare($updateQuery);
        $updateStmt->execute([$notes, $cancellationId]);
        
        $message = 'Cancellation request rejected';
    }

    // Add note to order_notes table
    try {
        $noteQuery = "INSERT INTO order_notes 
            (order_id, note_type, note, created_by, created_at) 
            VALUES (?, 'internal', ?, 'admin', CURRENT_TIMESTAMP)";
        $noteStmt = $pdo->prepare($noteQuery);
        $noteText = "Cancellation request " . ($action === 'approved' ? 'approved' : 'rejected');
        if ($notes) {
            $noteText .= ". " . $notes;
        }
        $noteStmt->execute([$cancellation['order_id'], $noteText]);
    } catch (PDOException $e) {
        // Continue without error
    }

    // Add timeline entry
    try {
        $timelineQuery = "INSERT INTO order_timeline 
            (order_id, event_type, title, description, created_by, created_at) 
            VALUES (?, 'cancellation', ?, ?, 'admin', CURRENT_TIMESTAMP)";
        $timelineStmt = $pdo->prepare($timelineQuery);
        $timelineTitle = $action === 'approved' ? 'Cancellation Approved' : 'Cancellation Rejected';
        $timelineStmt->execute([$cancellation['order_id'], $timelineTitle, $noteText]);
    } catch (PDOException $e) {
        // Continue without error
    }

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => $message
    ]);

} catch (PDOException $e) {
    $pdo->rollBack();
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
