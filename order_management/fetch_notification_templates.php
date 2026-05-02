<?php
header('Content-Type: application/json');
require_once '../db.php';

try {
    $conn = getConnection();
    
    // Check if notification_templates table exists
    $tables = $conn->query("SHOW TABLES LIKE 'notification_templates'")->fetchAll();
    
    if (count($tables) === 0) {
        echo json_encode([
            'success' => true,
            'templates' => []
        ]);
        exit;
    }
    
    // Get all templates
    $stmt = $conn->query("
        SELECT * FROM notification_templates 
        ORDER BY created_at DESC
    ");
    
    $templates = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'templates' => $templates
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
