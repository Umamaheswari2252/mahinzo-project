<?php
header('Content-Type: application/json');
require_once '../db.php';

try {
    $conn = getConnection();
    
    // Check if multi_payments table exists
    $tables = $conn->query("SHOW TABLES LIKE 'multi_payments'")->fetchAll();
    
    if (count($tables) === 0) {
        // Create table
        $conn->exec("
            CREATE TABLE IF NOT EXISTS multi_payments (
                id INT AUTO_INCREMENT PRIMARY KEY,
                order_id INT NOT NULL,
                payment_type ENUM('wallet_cod', 'advance_balance', 'giftcard_online', 'multiple') DEFAULT 'multiple',
                total_amount DECIMAL(10,2) NOT NULL,
                paid_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
                balance_due DECIMAL(10,2) NOT NULL DEFAULT 0,
                payment_methods JSON,
                payment_status ENUM('fully_paid', 'partially_paid', 'balance_due') DEFAULT 'partially_paid',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (order_id) REFERENCES orders(id),
                INDEX idx_payment_type (payment_type),
                INDEX idx_status (payment_status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
        // Simulate some multi-payment orders for demo
        createDemoMultiPayments($conn);
    }
    
    // Get all multi-payment orders
    $stmt = $conn->query("
        SELECT 
            m.*,
            o.order_number,
            o.customer_name,
            o.customer_phone,
            o.order_status
        FROM multi_payments m
        INNER JOIN orders o ON m.order_id = o.id
        ORDER BY m.created_at DESC
    ");
    
    $payments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Calculate statistics
    $stats = [
        'total' => count($payments),
        'wallet_cod' => 0,
        'partial' => 0,
        'pending_balance' => 0
    ];
    
    foreach ($payments as $payment) {
        if ($payment['payment_type'] === 'wallet_cod') $stats['wallet_cod']++;
        if ($payment['payment_status'] === 'partially_paid') $stats['partial']++;
        $stats['pending_balance'] += $payment['balance_due'];
    }
    
    echo json_encode([
        'success' => true,
        'payments' => $payments,
        'stats' => $stats
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}

function createDemoMultiPayments($conn) {
    // Get some recent orders
    $ordersStmt = $conn->query("SELECT id, total_amount FROM orders ORDER BY created_at DESC LIMIT 10");
    $orders = $ordersStmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach (array_slice($orders, 0, 3) as $order) {
        $totalAmount = $order['total_amount'];
        $paidAmount = $totalAmount * 0.7; // 70% paid
        $balanceDue = $totalAmount - $paidAmount;
        
        $paymentMethods = [
            ['method' => 'Wallet', 'amount' => $paidAmount, 'transaction_id' => 'WAL' . rand(100000, 999999)],
            ['method' => 'COD (Balance)', 'amount' => $balanceDue, 'transaction_id' => null]
        ];
        
        $stmt = $conn->prepare("
            INSERT INTO multi_payments 
            (order_id, payment_type, total_amount, paid_amount, balance_due, payment_methods, payment_status, created_at)
            VALUES (?, 'wallet_cod', ?, ?, ?, ?, 'partially_paid', NOW())
        ");
        
        $stmt->execute([
            $order['id'],
            $totalAmount,
            $paidAmount,
            $balanceDue,
            json_encode($paymentMethods)
        ]);
    }
}
?>
