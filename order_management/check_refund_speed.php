<?php
require_once '../db.php';
header('Content-Type: text/plain');

try {
    $stmt = $pdo->query("SHOW COLUMNS FROM order_refunds WHERE Field = 'refund_speed'");
    $column = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($column) {
        echo "✅ refund_speed column EXISTS in order_refunds table\n";
        echo "Type: " . $column['Type'] . "\n";
        echo "Null: " . $column['Null'] . "\n";
        echo "Default: " . ($column['Default'] ?? 'NULL') . "\n";
    } else {
        echo "❌ refund_speed column MISSING from order_refunds table\n";
    }
    
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
