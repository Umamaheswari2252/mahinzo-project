<?php
require_once __DIR__ . '/../db.php';

$q = $_GET['q'] ?? '';
$q = trim($q);

if ($q === "") {
    echo json_encode([]);
    exit;
}

$stmt = $pdo->prepare("
    SELECT id, company, name 
    FROM products 
    WHERE name LIKE ? OR company LIKE ?
    ORDER BY name 
    LIMIT 10
");
$stmt->execute(["%$q%", "%$q%"]);

$data = [];

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $data[] = [
        "id"      => $row['id'],
        "company" => $row['company'],
        "name"    => $row['name']
    ];
}

echo json_encode($data);
?>
