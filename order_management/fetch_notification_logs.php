<?php
header('Content-Type: application/json');
require_once '../db.php';

try {
    $conn = getConnection();
    
    // Check if notification_logs table exists
    $tables = $conn->query("SHOW TABLES LIKE 'notification_logs'")->fetchAll();
    
    if (count($tables) === 0) {
        echo json_encode([
            'success' => true,
            'logs' => []
        ]);
        exit;
    }
    
    // Get recent logs
    $stmt = $conn->query("
        SELECT * FROM notification_logs 
        ORDER BY created_at DESC 
        LIMIT 100
    ");
    
    $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'logs' => $logs
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
