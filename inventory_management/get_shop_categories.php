<?php
require_once __DIR__ . '/../db.php';

$shopId = (int)($_GET["shop_id"] ?? 0);

$q = $pdo->prepare("
    SELECT category_id 
    FROM shop_category_link 
    WHERE shop_id = ?
");
$q->execute([$shopId]);

echo json_encode($q->fetchAll(PDO::FETCH_COLUMN));
