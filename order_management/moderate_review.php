<?php
header('Content-Type: application/json');
require_once '../db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$reviewId = $_POST['review_id'] ?? null;
$status = $_POST['status'] ?? null;

if (!$reviewId || !$status) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit;
}

if (!in_array($status, ['approved', 'rejected'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid status']);
    exit;
}

try {
    $conn = getConnection();
    
    // Check if reviews table exists
    $tables = $conn->query("SHOW TABLES LIKE 'order_reviews'")->fetchAll();
    if (count($tables) === 0) {
        echo json_encode(['success' => false, 'message' => 'Reviews table not found']);
        exit;
    }
    
    // Update review status
    $stmt = $conn->prepare("
        UPDATE order_reviews 
        SET status = ?, 
            moderated_at = NOW() 
        WHERE id = ?
    ");
    $stmt->execute([$status, $reviewId]);
    
    echo json_encode([
        'success' => true,
        'message' => 'Review ' . $status . ' successfully'
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
