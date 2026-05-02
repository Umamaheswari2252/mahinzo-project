<?php
header('Content-Type: application/json');
require_once '../db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$type = $_POST['type'] ?? '';
$recipient = $_POST['recipient'] ?? '';
$subject = $_POST['subject'] ?? '';
$message = $_POST['message'] ?? '';

if (!$type || !$recipient || !$subject || !$message) {
    echo json_encode(['success' => false, 'message' => 'All fields are required']);
    exit;
}

if (!in_array($type, ['email', 'sms', 'whatsapp'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid notification type']);
    exit;
}

try {
    $conn = getConnection();
    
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
    
    // Simulate sending notification (In production, integrate with actual services)
    $status = 'sent'; // Simulated success
    $errorMessage = null;
    
    // In production, add actual integrations:
    // - Email: PHPMailer, SendGrid, AWS SES
    // - SMS: Twilio, MSG91, AWS SNS
    // - WhatsApp: Twilio WhatsApp API, Gupshup
    
    if ($type === 'email') {
        // For now, simulate success
        $status = 'sent';
    } elseif ($type === 'sms') {
        // For now, simulate success  
        $status = 'sent';
    } elseif ($type === 'whatsapp') {
        // For now, simulate success
        $status = 'sent';
    }
    
    // Log the notification
    $stmt = $conn->prepare("
        INSERT INTO notification_logs 
        (type, recipient, subject, message, status, error_message, sent_at, created_at)
        VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())
    ");
    
    $stmt->execute([$type, $recipient, $subject, $message, $status, $errorMessage]);
    
    echo json_encode([
        'success' => true,
        'message' => 'Notification sent successfully',
        'log_id' => $conn->lastInsertId(),
        'status' => $status
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
