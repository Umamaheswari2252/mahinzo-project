<?php
header('Content-Type: application/json');
require_once '../db.php';

try {
    $conn = getConnection();
    
    // Check if reviews table exists
    $tables = $conn->query("SHOW TABLES LIKE 'order_reviews'")->fetchAll();
    if (count($tables) === 0) {
        echo json_encode([
            'success' => false,
            'message' => 'Reviews table not found'
        ]);
        exit;
    }
    
    // Get all reviews
    $stmt = $conn->prepare("
        SELECT 
            r.*,
            o.order_number,
            o.customer_name,
            o.customer_email
        FROM order_reviews r
        LEFT JOIN orders o ON r.order_id = o.id
        ORDER BY r.created_at DESC
    ");
    $stmt->execute();
    $reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Calculate statistics
    $stats = [
        'total_reviews' => count($reviews),
        'avg_rating' => 0,
        'pending_reviews' => 0,
        'approved_reviews' => 0,
        'rejected_reviews' => 0,
        'rating_distribution' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0]
    ];
    
    $totalRating = 0;
    foreach ($reviews as $review) {
        $totalRating += $review['rating'];
        $stats['rating_distribution'][$review['rating']]++;
        
        if ($review['status'] === 'pending') $stats['pending_reviews']++;
        if ($review['status'] === 'approved') $stats['approved_reviews']++;
        if ($review['status'] === 'rejected') $stats['rejected_reviews']++;
    }
    
    if (count($reviews) > 0) {
        $stats['avg_rating'] = $totalRating / count($reviews);
    }
    
    echo json_encode([
        'success' => true,
        'reviews' => $reviews,
        'stats' => $stats
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>
