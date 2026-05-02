<?php
require_once '../db.php';
require_once '../includes/delivery_workflow.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$orderId = $_POST['order_id'] ?? null;
$staffId = $_POST['staff_id'] ?? null;
$notes = $_POST['notes'] ?? '';

if (!$orderId || !$staffId) {
    echo json_encode(['success' => false, 'message' => 'Order ID and Staff ID are required']);
    exit;
}

$result = mhnz_assign_order_to_staff($pdo, $orderId, $staffId, $notes, 1, 'Admin');
echo json_encode($result);
?>
