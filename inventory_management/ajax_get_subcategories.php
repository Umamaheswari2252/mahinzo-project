<?php
require_once __DIR__ . '/../db.php';

$main   = strtolower(trim($_GET["main"] ?? ""));
$shopId = intval($_GET["shop_id"] ?? 0);
$debug  = isset($_GET['debug']);

if (!$main || !$shopId) {
    echo "<option value=''>-- No Sub Categories --</option>";
    if ($debug) echo "<option>DEBUG: missing main/shop_id</option>";
    exit;
}

$stmt = $pdo->prepare("
    SELECT id, name
    FROM categories
    WHERE shop_id = :sid
      AND :main LIKE CONCAT('%', LOWER(shop_type), '%')
    ORDER BY sort_order, name
");
$stmt->execute([
    ':sid'  => $shopId,
    ':main' => $main
]);


$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!$rows) {
    echo "<option value=''>-- No Sub Categories Found --</option>";
    if ($debug) echo "<option>DEBUG: 0 rows for shop_type=$main</option>";
    exit;
}

echo "<option value=''>-- Select Sub Category --</option>";

foreach ($rows as $r) {
    $id   = (int)$r['id'];
    $name = htmlspecialchars($r['name'], ENT_QUOTES, 'UTF-8');
    echo "<option value='{$id}'>{$name}</option>";
}
