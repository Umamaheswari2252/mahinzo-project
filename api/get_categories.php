<?php
require_once __DIR__ . '/../db.php';

header("Content-Type: application/json");

try {

    $stmt = $pdo->query("
        SELECT 
            id,
            category_name,
            image_path,
            margin_percent,
            expenses_percent,
            status,
            display_order
        FROM shop_categories
        WHERE status = 'active'
        ORDER BY display_order ASC, id ASC
    ");

    $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        "status" => "success",
        "data" => $categories
    ]);

} catch (Exception $e) {

    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}