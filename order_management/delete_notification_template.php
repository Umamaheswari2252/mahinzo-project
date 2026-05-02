<?php
header('Content-Type: application/json');
require_once '../db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$templateId = $_POST['template_id'] ?? null;

if (!$templateId) {
    echo json_encode(['success' => false, 'message' => 'Template ID is required']);
    exit;
}

try {
    $conn = getConnection();
    
    // Check if template exists
    $stmt = $conn->prepare("SELECT id FROM notification_templates WHERE id = ?");
    $stmt->execute([$templateId]);
    
    if (!$stmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Template not found']);
        exit;
    }
    
    // Delete template
    $stmt = $conn->prepare("DELETE FROM notification_templates WHERE id = ?");
    $stmt->execute([$templateId]);
    
    echo json_encode([
        'success' => true,
        'message' => 'Template deleted successfully'
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
