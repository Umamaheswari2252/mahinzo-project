<?php
header('Content-Type: application/json');
require_once '../db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$customerEmail = $_POST['customer_email'] ?? '';
$type = $_POST['type'] ?? '';
$message = $_POST['message'] ?? '';

if (!$customerEmail || !$type || !$message) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit;
}

try {
    $conn = getConnection();
    
    // Create table if not exists
    $conn->exec("
        CREATE TABLE IF NOT EXISTS customer_communications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            customer_email VARCHAR(255) NOT NULL,
            type ENUM('Call', 'Email', 'SMS', 'WhatsApp', 'Note') NOT NULL,
            message TEXT,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_customer (customer_email),
            INDEX idx_type (type)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    
    // Insert communication log
    $stmt = $conn->prepare("
        INSERT INTO customer_communications 
        (customer_email, type, message, created_at)
        VALUES (?, ?, ?, NOW())
    ");
    
    $stmt->execute([$customerEmail, $type, $message]);
    
    echo json_encode([
        'success' => true,
        'message' => 'Communication logged successfully'
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
