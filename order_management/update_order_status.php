<?php
// update_order_status.php - Update order status (single or bulk)
header('Content-Type: application/json');

// Include database connection
require_once '../db.php';
require_once '../includes/delivery_workflow.php';

// Get POST data
$orderIds = isset($_POST['order_ids']) ? json_decode($_POST['order_ids'], true) : [];
$newStatus = isset($_POST['new_status']) ? trim($_POST['new_status']) : '';
$note = isset($_POST['note']) ? trim($_POST['note']) : '';

if (empty($orderIds) || !is_array($orderIds)) {
    echo json_encode([
        'success' => false,
        'message' => 'No orders selected'
    ]);
    exit;
}

if (empty($newStatus)) {
    echo json_encode([
        'success' => false,
        'message' => 'New status is required'
    ]);
    exit;
}

try {
    if (!isset($pdo)) {
        throw new PDOException('Database connection not available');
    }

    $updatedCount = 0;
    $errors = [];

    foreach ($orderIds as $orderId) {
        $result = mhnz_update_order_status($pdo, $orderId, $newStatus, $note, 'Admin', 1, 'Admin');
        if ($result['success']) {
            $updatedCount++;
        } else {
            $errors[] = 'Order #' . (int) $orderId . ': ' . $result['message'];
        }
    }

    echo json_encode([
        'success' => $updatedCount > 0,
        'message' => $updatedCount > 0
            ? "Successfully updated $updatedCount order(s)" . (!empty($errors) ? '. Some orders were skipped.' : '')
            : ($errors[0] ?? 'No orders were updated'),
        'updated_count' => $updatedCount,
        'errors' => $errors
    ]);
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}

?>
