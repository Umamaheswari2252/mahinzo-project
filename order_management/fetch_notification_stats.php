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
            'stats' => [
                'total' => 0,
                'sent' => 0,
                'failed' => 0,
                'pending' => 0
            ]
        ]);
        exit;
    }
    
    // Get statistics
    $stmt = $conn->query("
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as sent,
            SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending
        FROM notification_logs
    ");
    
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'stats' => [
            'total' => (int)$stats['total'],
            'sent' => (int)$stats['sent'],
            'failed' => (int)$stats['failed'],
            'pending' => (int)$stats['pending']
        ]
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
