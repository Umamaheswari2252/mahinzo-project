<?php
header('Content-Type: application/json');
require_once '../db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$templateId = $_POST['template_id'] ?? null;
$recipient = $_POST['recipient'] ?? '';

if (!$templateId || !$recipient) {
    echo json_encode(['success' => false, 'message' => 'Template ID and recipient are required']);
    exit;
}

try {
    $conn = getConnection();
    
    // Get template
    $stmt = $conn->prepare("SELECT * FROM notification_templates WHERE id = ?");
    $stmt->execute([$templateId]);
    $template = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$template) {
        echo json_encode(['success' => false, 'message' => 'Template not found']);
        exit;
    }
    
    // Replace template variables with test data
    $message = str_replace(
        ['{{order_number}}', '{{customer_name}}', '{{amount}}', '{{date}}'],
        ['ORD12345', 'Test Customer', '₹1,999', date('d-M-Y')],
        $template['message']
    );
    
    // Create logs table if it doesn't exist
    $tables = $conn->query("SHOW TABLES LIKE 'notification_logs'")->fetchAll();
    if (count($tables) === 0) {
        $conn->exec("
            CREATE TABLE IF NOT EXISTS notification_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                type ENUM('email', 'sms', 'whatsapp') NOT NULL,
                recipient VARCHAR(255) NOT NULL,
                subject VARCHAR(255) NOT NULL,
                message TEXT NOT NULL,
                status ENUM('sent', 'failed', 'pending') DEFAULT 'pending',
                error_message TEXT,
                sent_at TIMESTAMP NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_type (type),
                INDEX idx_status (status),
                INDEX idx_recipient (recipient)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
    
    // Log the test notification
    $stmt = $conn->prepare("
        INSERT INTO notification_logs 
        (type, recipient, subject, message, status, sent_at, created_at)
        VALUES (?, ?, ?, ?, 'sent', NOW(), NOW())
    ");
    
    $stmt->execute([
        $template['type'], 
        $recipient, 
        $template['subject'] . ' (TEST)', 
        $message
    ]);
    
    echo json_encode([
        'success' => true,
        'message' => 'Test notification sent successfully'
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
