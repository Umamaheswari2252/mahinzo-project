<?php
require_once __DIR__ . '/../db.php';

$name = trim($_GET['name'] ?? '');

$stmt = $pdo->prepare("SELECT id FROM shops WHERE shop_name = :n");
$stmt->execute([':n' => $name]);

$row = $stmt->fetch(PDO::FETCH_ASSOC);

echo json_encode([
    'shop_id' => $row['id'] ?? null
]);
?>
