<?php
header('Content-Type: application/json');
require_once '../db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$name = $_POST['name'] ?? '';
$type = $_POST['type'] ?? '';
$event = $_POST['event'] ?? '';
$subject = $_POST['subject'] ?? '';
$message = $_POST['message'] ?? '';

if (!$name || !$type || !$event || !$subject || !$message) {
    echo json_encode(['success' => false, 'message' => 'All fields are required']);
    exit;
}

if (!in_array($type, ['email', 'sms', 'whatsapp'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid notification type']);
    exit;
}

try {
    $conn = getConnection();
    
    // Create table if it doesn't exist
    $tables = $conn->query("SHOW TABLES LIKE 'notification_templates'")->fetchAll();
    if (count($tables) === 0) {
        $conn->exec("
            CREATE TABLE IF NOT EXISTS notification_templates (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                type ENUM('email', 'sms', 'whatsapp') NOT NULL,
                event VARCHAR(100) NOT NULL,
                subject VARCHAR(255) NOT NULL,
                message TEXT NOT NULL,
                is_active TINYINT(1) DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_type (type),
                INDEX idx_event (event)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
    
    // Insert template
    $stmt = $conn->prepare("
        INSERT INTO notification_templates 
        (name, type, event, subject, message, created_at)
        VALUES (?, ?, ?, ?, ?, NOW())
    ");
    
    $stmt->execute([$name, $type, $event, $subject, $message]);
    
    echo json_encode([
        'success' => true,
        'message' => 'Template saved successfully',
        'template_id' => $conn->lastInsertId()
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
