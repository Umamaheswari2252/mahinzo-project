<?php
require_once '../db.php';
header('Content-Type: application/json');

try {
    // Check order_refunds table structure
    $columns = $pdo->query("SHOW COLUMNS FROM order_refunds")->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'table' => 'order_refunds',
        'columns' => $columns
    ], JSON_PRETTY_PRINT);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
