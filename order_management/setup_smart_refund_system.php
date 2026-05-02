<?php
// setup_smart_refund_system.php
// Creates database tables for smart instant refund & anti-abuse system

require_once '../db.php';

header('Content-Type: application/json');

try {
    // Note: Not using transaction for table creation due to potential foreign key issues
    
    // 1. Add payment tracking columns to orders table (check if exists first)
    $columnsToAdd = [
        'payment_capture_status' => "ENUM('initiated', 'authorized', 'captured', 'void', 'refunded') DEFAULT 'initiated'",
        'payment_authorized_at' => 'TIMESTAMP NULL',
        'payment_captured_at' => 'TIMESTAMP NULL',
        'refund_processed_at' => 'TIMESTAMP NULL',
        'refund_method' => "ENUM('void', 'refund', 'wallet') NULL",
        'refund_speed' => "ENUM('instant', 'delayed') NULL"
    ];
    
    foreach ($columnsToAdd as $column => $definition) {
        try {
            $checkColumn = $pdo->query("SHOW COLUMNS FROM orders LIKE '$column'");
            if ($checkColumn->rowCount() == 0) {
                $pdo->exec("ALTER TABLE orders ADD COLUMN $column $definition");
            }
        } catch (PDOException $e) {
            // Column might already exist, continue
        }
    }
    
    // 2. Create user_cancel_history table for anti-abuse tracking (no foreign key initially)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_cancel_history (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            order_id INT NOT NULL,
            cancel_timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            time_since_order_seconds INT NOT NULL,
            refund_type ENUM('void', 'refund') NOT NULL,
            refund_speed ENUM('instant', 'delayed') NOT NULL,
            cancel_reason TEXT,
            INDEX idx_user_id (user_id),
            INDEX idx_order_id (order_id),
            INDEX idx_cancel_timestamp (cancel_timestamp)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    
    // 3. Create payment_gateway_logs table for tracking void/refund operations (no foreign key initially)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS payment_gateway_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            operation_type ENUM('authorize', 'capture', 'void', 'refund') NOT NULL,
            gateway_response TEXT,
            gateway_transaction_id VARCHAR(255),
            amount DECIMAL(10,2),
            status ENUM('success', 'failed', 'pending') DEFAULT 'pending',
            processing_time_ms INT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_order_id (order_id),
            INDEX idx_operation_type (operation_type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    
    // 4. Create/update order_refunds table structure (no foreign key initially)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS order_refunds (
            id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            refund_type ENUM('Full', 'Partial') DEFAULT 'Full',
            refund_amount DECIMAL(10,2) NOT NULL,
            status ENUM('initiated', 'processing', 'completed', 'failed') DEFAULT 'initiated',
            refund_method ENUM('void', 'refund', 'wallet') NOT NULL,
            refund_speed ENUM('instant', 'delayed') NOT NULL,
            estimated_completion_time TIMESTAMP NULL,
            actual_completion_time TIMESTAMP NULL,
            reason TEXT,
            reason_category VARCHAR(100),
            requested_by INT,
            requested_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            processed_by VARCHAR(100),
            processed_at TIMESTAMP NULL,
            gateway_refund_id VARCHAR(255),
            gateway_response TEXT,
            customer_note TEXT,
            INDEX idx_order_id (order_id),
            INDEX idx_status (status),
            INDEX idx_refund_method (refund_method)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    
    // 5. Create SMS notification queue table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS sms_notification_queue (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT,
            phone_number VARCHAR(20) NOT NULL,
            message TEXT NOT NULL,
            sms_type ENUM('order_cancel', 'refund_instant', 'refund_delayed', 'refund_complete') NOT NULL,
            order_id INT,
            status ENUM('pending', 'sent', 'failed') DEFAULT 'pending',
            sent_at TIMESTAMP NULL,
            delivery_status VARCHAR(50),
            gateway_message_id VARCHAR(255),
            retry_count INT DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_status (status),
            INDEX idx_order_id (order_id),
            INDEX idx_phone (phone_number)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    
    echo json_encode([
        'success' => true,
        'message' => 'Smart refund system setup completed successfully',
        'tables_created' => [
            'user_cancel_history',
            'payment_gateway_logs',
            'order_refunds (updated)',
            'sms_notification_queue'
        ],
        'columns_added' => [
            'orders.payment_capture_status',
            'orders.payment_authorized_at',
            'orders.payment_captured_at',
            'orders.refund_processed_at',
            'orders.refund_method',
            'orders.refund_speed'
        ]
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'trace' => $e->getTraceAsString()
    ]);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'trace' => $e->getTraceAsString()
    ]);
}
