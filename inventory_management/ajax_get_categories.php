<?php
require_once __DIR__ . '/../db.php';

$shopId = intval($_GET["shop_id"] ?? 0);

if (!$shopId) {
    echo "<option value=''>-- Select Category --</option>";
    exit;
}

/**
 * This reads from shop_category_link + shop_categories
 * so it shows EXACTLY the categories mapped in Add Shop page.
 */
$stmt = $pdo->prepare("
    SELECT sc.id, sc.category_name, sc.base_barcode
    FROM shop_category_link scl
    JOIN shop_categories sc ON scl.category_id = sc.id
    WHERE scl.shop_id = :sid
    ORDER BY sc.category_name ASC
");
$stmt->execute([':sid' => $shopId]);

$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!$rows) {
    echo "<option value=''>-- No Categories Found --</option>";
    exit;
}

echo "<option value=''>-- Select Category --</option>";

foreach ($rows as $c) {
    $id     = (int)$c['id'];
    $name   = htmlspecialchars($c['category_name'], ENT_QUOTES, 'UTF-8'); // e.g. Bakery, Hotel
    $prefix = htmlspecialchars($c['base_barcode'], ENT_QUOTES, 'UTF-8');
    $slug   = strtolower(trim($c['category_name']));                      // bakery, hotel, meats...

    echo "<option 
            value='{$id}' 
            data-name='{$slug}' 
            data-shop-type='{$slug}'
            data-prefix='{$prefix}'
          >{$name}</option>";
}
