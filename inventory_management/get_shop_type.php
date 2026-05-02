<?php
require_once __DIR__ . '/../db.php';

$id = intval($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT LOWER(category_name) AS shop_type FROM shop_categories WHERE id = :id");
$stmt->execute([':id' => $id]);

echo json_encode($stmt->fetch(PDO::FETCH_ASSOC));
