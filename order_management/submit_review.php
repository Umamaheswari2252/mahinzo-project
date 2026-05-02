<?php
header('Content-Type: application/json');
require_once '../db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$orderId = $_POST['order_id'] ?? null;
$customerName = $_POST['customer_name'] ?? '';
$customerEmail = $_POST['customer_email'] ?? '';
$rating = $_POST['rating'] ?? null;
$productRating = $_POST['product_rating'] ?? null;
$deliveryRating = $_POST['delivery_rating'] ?? null;
$reviewText = $_POST['review_text'] ?? '';

if (!$orderId || !$rating) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit;
}

if ($rating < 1 || $rating > 5) {
    echo json_encode(['success' => false, 'message' => 'Invalid rating']);
    exit;
}

try {
    $conn = $pdo;
    
    // Check if customer already reviewed this order
    $tables = $conn->query("SHOW TABLES LIKE 'order_reviews'")->fetchAll();
    if (count($tables) > 0) {
        $checkStmt = $conn->prepare("SELECT id FROM order_reviews WHERE order_id = ? AND customer_email = ?");
        $checkStmt->execute([$orderId, $customerEmail]);
        if ($checkStmt->fetch()) {
            echo json_encode(['success' => false, 'message' => 'You have already reviewed this order']);
            exit;
        }
    } else {
        // Create reviews table if it doesn't exist
        $conn->exec("
            CREATE TABLE IF NOT EXISTS order_reviews (
                id INT AUTO_INCREMENT PRIMARY KEY,
                order_id INT NOT NULL,
                customer_name VARCHAR(255),
                customer_email VARCHAR(255),
                rating INT NOT NULL,
                product_rating INT,
                delivery_rating INT,
                review_text TEXT,
                status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                moderated_at TIMESTAMP NULL,
                INDEX idx_order_id (order_id),
                INDEX idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }
    
    // Insert review
    $stmt = $conn->prepare("
        INSERT INTO order_reviews 
        (order_id, customer_name, customer_email, rating, product_rating, delivery_rating, review_text, status, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', NOW())
    ");
    
    $stmt->execute([
        $orderId,
        $customerName,
        $customerEmail,
        $rating,
        $productRating ?? $rating,
        $deliveryRating ?? $rating,
        $reviewText
    ]);
    
    echo json_encode([
        'success' => true,
        'message' => 'Thank you for your review! It will be published after moderation.',
        'review_id' => $conn->lastInsertId()
    ]);
    
} catch (Throwable $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
