<?php
require_once '../db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$returnId = $_POST['return_id'] ?? null;
$condition = $_POST['condition'] ?? 'New';
$notes = $_POST['notes'] ?? '';

if (!$returnId) {
    echo json_encode(['success' => false, 'message' => 'Return ID is required']);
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

    if (!in_array($return['return_status'], ['Approved', 'Picked Up'], true)) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Only approved or picked-up returns can be marked as received']);
        exit;
    }

    // Update return status to Inspecting
    $updateQuery = "UPDATE order_returns SET 
        return_status = 'Inspecting',
        received_at = CURRENT_TIMESTAMP,
        inspection_status = 'Pending',
        admin_notes = TRIM(CONCAT(
            IFNULL(NULLIF(admin_notes, ''), ''),
            CASE WHEN IFNULL(NULLIF(admin_notes, ''), '') <> '' THEN ' | ' ELSE '' END,
            'Condition: ',
            ?,
            CASE WHEN ? <> '' THEN CONCAT('. ', ?) ELSE '' END
        )),
        updated_at = CURRENT_TIMESTAMP
    WHERE id = ?";
    
    $updateStmt = $pdo->prepare($updateQuery);
    $updateStmt->execute([$condition, $notes, $notes, $returnId]);

    // Update return items if table exists
    try {
        $itemsQuery = "UPDATE order_return_items SET 
            `condition` = ?
        WHERE return_id = ?";
        $itemsStmt = $pdo->prepare($itemsQuery);
        $itemsStmt->execute([$condition, $returnId]);
    } catch (PDOException $e) {
        // Continue without error
    }

    // Add note to order_notes table
    try {
        $noteQuery = "INSERT INTO order_notes 
            (order_id, note_type, note, created_by, created_at) 
            VALUES (?, 'internal', ?, 'admin', CURRENT_TIMESTAMP)";
        $noteStmt = $pdo->prepare($noteQuery);
        $noteText = "Return received. Condition: " . $condition . ". " . $notes;
        $noteStmt->execute([$return['order_id'], $noteText]);
    } catch (PDOException $e) {
        // Continue without error
    }

    // Add timeline entry
    try {
        $timelineQuery = "INSERT INTO order_timeline 
            (order_id, event_type, title, description, created_by, created_at) 
            VALUES (?, 'return', 'Return Received', ?, 'admin', CURRENT_TIMESTAMP)";
        $timelineStmt = $pdo->prepare($timelineQuery);
        $timelineDesc = "Product returned and received. Now under inspection. Condition: " . $condition;
        $timelineStmt->execute([$return['order_id'], $timelineDesc]);
    } catch (PDOException $e) {
        // Continue without error
    }

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Return marked as received and moved to inspection'
    ]);

} catch (PDOException $e) {
    $pdo->rollBack();
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
