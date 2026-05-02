<?php
require_once '../db.php';
header('Content-Type: application/json');

try {
    // Check if orders table columns exist
    $columns = $pdo->query("SHOW COLUMNS FROM orders")->fetchAll(PDO::FETCH_ASSOC);
    
    $requiredColumns = [
        'payment_capture_status',
        'payment_authorized_at',
        'payment_captured_at',
        'refund_processed_at',
        'refund_method',
        'refund_speed'
    ];
    
    $existingColumns = array_column($columns, 'Field');
    $missingColumns = [];
    
    foreach ($requiredColumns as $col) {
        if (!in_array($col, $existingColumns)) {
            $missingColumns[] = $col;
        }
    }
    
    if (!empty($missingColumns)) {
        // Add missing columns
        foreach ($missingColumns as $column) {
            $definition = '';
            switch ($column) {
                case 'payment_capture_status':
                    $definition = "ENUM('initiated', 'authorized', 'captured', 'void', 'refunded') DEFAULT 'initiated'";
                    break;
                case 'payment_authorized_at':
                case 'payment_captured_at':
                case 'refund_processed_at':
                    $definition = 'TIMESTAMP NULL';
                    break;
                case 'refund_method':
                    $definition = "ENUM('void', 'refund', 'wallet') NULL";
                    break;
                case 'refund_speed':
                    $definition = "ENUM('instant', 'delayed') NULL";
                    break;
            }
            
            $pdo->exec("ALTER TABLE orders ADD COLUMN $column $definition");
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'Missing columns added successfully',
            'added_columns' => $missingColumns
        ]);
    } else {
        echo json_encode([
            'success' => true,
            'message' => 'All required columns already exist',
            'existing_columns' => $requiredColumns
        ]);
    }
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
