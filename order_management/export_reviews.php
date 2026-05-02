<?php
require_once '../db.php';

try {
    $conn = getConnection();
    
    // Check if reviews table exists
    $tables = $conn->query("SHOW TABLES LIKE 'order_reviews'")->fetchAll();
    if (count($tables) === 0) {
        die('Reviews table not found');
    }
    
    // Get all reviews
    $stmt = $conn->prepare("
        SELECT 
            r.*,
            o.order_number,
            o.customer_name,
            o.customer_email,
            o.customer_phone
        FROM order_reviews r
        LEFT JOIN orders o ON r.order_id = o.id
        ORDER BY r.created_at DESC
    ");
    $stmt->execute();
    $reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Set headers for CSV download
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=reviews_export_' . date('Y-m-d_His') . '.csv');
    
    // Create output stream
    $output = fopen('php://output', 'w');
    
    // Add UTF-8 BOM for Excel compatibility
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    // Write CSV header
    fputcsv($output, [
        'Review ID',
        'Order Number',
        'Customer Name',
        'Customer Email',
        'Phone',
        'Overall Rating',
        'Product Rating',
        'Delivery Rating',
        'Review Text',
        'Status',
        'Created Date',
        'Moderated Date'
    ]);
    
    // Write data rows
    foreach ($reviews as $review) {
        fputcsv($output, [
            $review['id'],
            $review['order_number'],
            $review['customer_name'],
            $review['customer_email'],
            $review['customer_phone'] ?? '',
            $review['rating'] . '/5',
            $review['product_rating'] . '/5',
            $review['delivery_rating'] . '/5',
            $review['review_text'] ?? '',
            strtoupper($review['status']),
            date('d-M-Y H:i', strtotime($review['created_at'])),
            $review['moderated_at'] ? date('d-M-Y H:i', strtotime($review['moderated_at'])) : 'Not Moderated'
        ]);
    }
    
    fclose($output);
    
} catch (PDOException $e) {
    die('Database error: ' . $e->getMessage());
}
?>
