<?php
require_once '../db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$returnId = $_POST['return_id'] ?? null;
$result = $_POST['result'] ?? 'accepted'; // 'accepted' or 'rejected after inspection'
$refundAmount = $_POST['refund_amount'] ?? 0;
$notes = $_POST['notes'] ?? '';

if (!$returnId) {
    echo json_encode(['success' => false, 'message' => 'Return ID is required']);
    exit;
}

if (!in_array($result, ['accepted', 'rejected after inspection'], true)) {
    echo json_encode(['success' => false, 'message' => 'Invalid inspection result']);
    exit;
}

try {
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'order_returns'");
    if ($tableCheck->rowCount() === 0) {
        echo json_encode(['success' => false, 'message' => 'Returns table does not exist']);
        exit;
    }

    $pdo->beginTransaction();

    // Check if return exists
    $checkQuery = "SELECT * FROM order_returns WHERE id = ?";
    $checkStmt = $pdo->prepare($checkQuery);
    $checkStmt->execute([$returnId]);
    $return = $checkStmt->fetch(PDO::FETCH_ASSOC);

    if (!$return) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Return not found']);
        exit;
    }

    if (($return['return_status'] ?? '') !== 'Inspecting') {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Only inspecting returns can be completed']);
        exit;
    }

    // Update return based on inspection result
    if ($result === 'accepted') {
        $newStatus = 'Refund Initiated';
        $inspectionStatus = 'Pass';
        
        $updateQuery = "UPDATE order_returns SET 
            return_status = ?,
            inspection_status = ?,
            inspected_by = 1,
            inspected_at = CURRENT_TIMESTAMP,
            inspection_notes = ?,
            refund_amount = ?,
            refund_initiated_at = CURRENT_TIMESTAMP,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = ?";
        
        $updateStmt = $pdo->prepare($updateQuery);
        $updateStmt->execute([$newStatus, $inspectionStatus, $notes, $refundAmount, $returnId]);
        
        // Create refund entry in order_refunds table if exists
        try {
            $refundQuery = "INSERT INTO order_refunds 
                (order_id, refund_type, refund_amount, status, reason, reason_category, requested_by, requested_at, customer_note) 
                SELECT order_id, return_type, ?, 'processing', return_reason, return_reason_category, 1, CURRENT_TIMESTAMP, ?
                FROM order_returns WHERE id = ?";
            $refundStmt = $pdo->prepare($refundQuery);
            $refundStmt->execute([$refundAmount, $notes, $returnId]);
        } catch (PDOException $e) {
            // Continue without error
        }
        
        $message = 'Inspection passed. Refund initiated.';
    } else {
        $newStatus = 'Rejected After Inspection';
        $inspectionStatus = 'Fail';
        
        $updateQuery = "UPDATE order_returns SET 
            return_status = ?,
            inspection_status = ?,
            inspected_by = 1,
            inspected_at = CURRENT_TIMESTAMP,
            inspection_notes = ?,
            rejection_reason = ?,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = ?";
        
        $updateStmt = $pdo->prepare($updateQuery);
        $updateStmt->execute([$newStatus, $inspectionStatus, $notes, $notes, $returnId]);
        
        $message = 'Inspection failed. Return rejected.';
    }

    // Update return items inspection result
    try {
        $itemsQuery = "UPDATE order_return_items SET 
            inspection_result = ?,
            inspection_notes = ?
        WHERE return_id = ?";
        $itemsStmt = $pdo->prepare($itemsQuery);
        $itemsResult = $result === 'accepted' ? 'Accepted' : 'Rejected';
        $itemsStmt->execute([$itemsResult, $notes, $returnId]);
    } catch (PDOException $e) {
        // Continue without error
    }

    // Add note to order_notes table
    try {
        $noteQuery = "INSERT INTO order_notes 
            (order_id, note_type, note, created_by, created_at) 
            VALUES (?, 'internal', ?, 'admin', CURRENT_TIMESTAMP)";
        $noteStmt = $pdo->prepare($noteQuery);
        $noteText = "Return inspection completed. Result: " . ($result === 'accepted' ? 'Accepted' : 'Rejected') . ". " . $notes;
        $noteStmt->execute([$return['order_id'], $noteText]);
    } catch (PDOException $e) {
        // Continue without error
    }

    // Add timeline entry
    try {
        $timelineQuery = "INSERT INTO order_timeline 
            (order_id, event_type, title, description, created_by, created_at) 
            VALUES (?, 'return', ?, ?, 'admin', CURRENT_TIMESTAMP)";
        $timelineStmt = $pdo->prepare($timelineQuery);
        $timelineTitle = $result === 'accepted' ? 'Inspection Passed - Refund Initiated' : 'Inspection Failed - Return Rejected';
        $timelineDesc = $noteText;
        $timelineStmt->execute([$return['order_id'], $timelineTitle, $timelineDesc]);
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
