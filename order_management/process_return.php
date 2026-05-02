<?php
require_once '../db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$returnId = $_POST['return_id'] ?? null;
$action = $_POST['action'] ?? null; // 'approved' or 'rejected'
$pickupDate = $_POST['pickup_date'] ?? null;
$notes = $_POST['notes'] ?? '';

if (!$returnId || !$action) {
    echo json_encode(['success' => false, 'message' => 'Return ID and action are required']);
    exit;
}

if (!in_array($action, ['approved', 'rejected'], true)) {
    echo json_encode(['success' => false, 'message' => 'Invalid return action']);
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

    if (($return['return_status'] ?? '') !== 'Requested') {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Return has already been processed']);
        exit;
    }

    // Update return status
    if ($action === 'approved') {
        $updateQuery = "UPDATE order_returns SET 
            return_status = 'Approved',
            approved_by = 1,
            approved_at = CURRENT_TIMESTAMP,
            pickup_scheduled_at = ?,
            admin_notes = ?,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = ?";
        $updateStmt = $pdo->prepare($updateQuery);
        $updateStmt->execute([$pickupDate, $notes, $returnId]);
        
        $message = 'Return approved successfully';
    } else {
        $updateQuery = "UPDATE order_returns SET 
            return_status = 'Rejected',
            rejection_reason = ?,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = ?";
        $updateStmt = $pdo->prepare($updateQuery);
        $updateStmt->execute([$notes, $returnId]);
        
        $message = 'Return rejected';
    }

    // Add note to order_notes table (if exists)
    try {
        $noteQuery = "INSERT INTO order_notes 
            (order_id, note_type, note, created_by, created_at) 
            VALUES (?, 'internal', ?, 'admin', CURRENT_TIMESTAMP)";
        $noteStmt = $pdo->prepare($noteQuery);
        $noteText = "Return request " . ($action === 'approved' ? 'approved' : 'rejected');
        if ($notes) {
            $noteText .= ". " . $notes;
        }
        $noteStmt->execute([$return['order_id'], $noteText]);
    } catch (PDOException $e) {
        // Continue without error
    }

    // Add timeline entry (if table exists)
    try {
        $timelineQuery = "INSERT INTO order_timeline 
            (order_id, event_type, title, description, created_by, created_at) 
            VALUES (?, 'return', ?, ?, 'admin', CURRENT_TIMESTAMP)";
        $timelineStmt = $pdo->prepare($timelineQuery);
        $timelineTitle = $action === 'approved' ? 'Return Approved' : 'Return Rejected';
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
