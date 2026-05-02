<?php
require_once '../db.php';
header('Content-Type: application/json');

try {
    // Add missing columns to order_refunds table for smart refund system
    
    $columnsToAdd = [
        "ADD COLUMN refund_speed ENUM('instant', 'delayed') NULL AFTER refund_method",
        "ADD COLUMN estimated_completion_time TIMESTAMP NULL",
        "ADD COLUMN actual_completion_time TIMESTAMP NULL",
        "MODIFY COLUMN refund_method ENUM('void', 'refund', 'wallet', 'bank', 'original_payment') NULL"
    ];
    
    $added = [];
    $errors = [];
    
    foreach ($columnsToAdd as $alteration) {
        try {
            $pdo->exec("ALTER TABLE order_refunds $alteration");
            $added[] = $alteration;
        } catch (PDOException $e) {
            // Column might already exist
            if (strpos($e->getMessage(), 'Duplicate column') === false) {
                $errors[] = $e->getMessage();
            }
        }
    }
    
    echo json_encode([
        'success' => count($errors) === 0,
        'message' => 'order_refunds table updated for smart refund system',
        'alterations_applied' => $added,
        'errors' => $errors
    ], JSON_PRETTY_PRINT);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
