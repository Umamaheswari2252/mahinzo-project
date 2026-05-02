<?php
require_once '../db.php';
require_once '../includes/delivery_workflow.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$assignmentId = $_POST['assignment_id'] ?? null;
$newStaffId = $_POST['new_staff_id'] ?? null;
$reason = $_POST['reason'] ?? '';

if (!$assignmentId || !$newStaffId) {
    echo json_encode(['success' => false, 'message' => 'Assignment ID and new Staff ID are required']);
    exit;
}

$result = mhnz_reassign_order_to_staff($pdo, $assignmentId, $newStaffId, $reason, 1, 'Admin');
echo json_encode($result);
?>
