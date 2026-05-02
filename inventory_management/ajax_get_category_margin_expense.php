<?php
require_once __DIR__ . '/../db.php';
$catId = isset($_GET['category_id']) ? (int)$_GET['category_id'] : 0;
if (!$catId) { echo json_encode(['error'=>'No category id']); exit; }
$stmt = $pdo->prepare("SELECT margin_percent, expenses_percent FROM shop_categories WHERE id = ? LIMIT 1");
$stmt->execute([$catId]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);
if ($row) {
    echo json_encode($row);
} else {
    echo json_encode(['margin_percent'=>'','expenses_percent'=>'']);
}
