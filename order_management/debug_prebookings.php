<?php
session_start();
require_once __DIR__ . '/../db.php';

// Force admin session for testing
if (!isset($_SESSION['role'])) {
    $_SESSION['role'] = 'admin';
}

echo "<h1>Debug: Prebooking Orders</h1>";
echo "<style>body{font-family:Arial;padding:20px}pre{background:#f5f5f5;padding:15px;border-radius:5px}</style>";

try {
    // Count total prebookings
    $count = $pdo->query("SELECT COUNT(*) FROM prebookings")->fetchColumn();
    echo "<h2>Total Prebookings: $count</h2>";
    
    if ($count > 0) {
        // Get all prebookings
        $query = "
            SELECT 
                p.*,
                pm.display_name as product_display_name,
                pm.tamil_name as product_tamil_name
            FROM prebookings p
            LEFT JOIN product_master pm ON pm.id = p.product_master_id
            ORDER BY p.created_at DESC
        ";
        
        $prebookings = $pdo->query($query)->fetchAll(PDO::FETCH_ASSOC);
        
        echo "<h3>Prebookings List:</h3>";
        foreach ($prebookings as $booking) {
            echo "<div style='background:white;padding:15px;margin:10px 0;border-radius:8px;border-left:4px solid #4a0080'>";
            echo "<h4>#PB" . str_pad($booking['id'], 6, '0', STR_PAD_LEFT) . " - " . htmlspecialchars($booking['customer_name']) . "</h4>";
            echo "<p><strong>Product:</strong> " . htmlspecialchars($booking['product_name']) . "</p>";
            echo "<p><strong>Quantity:</strong> " . $booking['quantity'] . " kg</p>";
            echo "<p><strong>Amount:</strong> ₹" . number_format($booking['total_amount'], 2) . "</p>";
            echo "<p><strong>Delivery Date:</strong> " . $booking['delivery_date'] . "</p>";
            echo "<p><strong>Status:</strong> <span style='background:" . 
                 ($booking['status'] === 'pending' ? '#ffc107' : 
                 ($booking['status'] === 'confirmed' ? '#28a745' : 
                 ($booking['status'] === 'cancelled' ? '#dc3545' : '#6c757d'))) . 
                 ";color:white;padding:4px 8px;border-radius:4px'>" . 
                 strtoupper($booking['status']) . "</span></p>";
            echo "<p><strong>Created:</strong> " . $booking['created_at'] . "</p>";
            echo "</div>";
        }
        
        echo "<br><br>";
        echo "<a href='prebooking_orders.php' style='display:inline-block;padding:12px 24px;background:#4a0080;color:white;text-decoration:none;border-radius:8px;font-weight:600'>Go to Prebooking Orders Page</a>";
        
    } else {
        echo "<p>❌ No prebookings found in database!</p>";
        echo "<p>Test data insertion from earlier should have created at least 2 prebookings.</p>";
        echo "<br><a href='../test_prebooking_submit.php'>Run Test Insert</a>";
    }
    
} catch (PDOException $e) {
    echo "<p style='color:red'>Database Error: " . $e->getMessage() . "</p>";
}
