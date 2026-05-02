<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../functions.php';

// Fetch all non-deleted variants
$sql = "SELECT v.*, p.name AS product_name, p.brand, c.name AS category_name
        FROM variants v
        JOIN products p ON p.id = v.product_id
        JOIN categories c ON c.id = p.category_id
        WHERE v.is_deleted = 0
        ORDER BY v.created_at DESC";
$stmt = $pdo->query($sql);
$rows = $stmt->fetchAll();
// Log inventory export action
log_action($pdo, "inventory", "export", null, [
    "rows_exported" => count($rows)
]);


// CSV headers
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=inventory_export_' . date('Ymd_His') . '.csv');

$output = fopen("php://output", "w");

// CSV columns
fputcsv($output, [
    'Category', 'Product', 'Brand', 'Variant',
    'Quantity', 'Purchase Price', 'Selling Price',
    'MFD', 'EXP', 'Batch', 'Barcode'
]);

foreach ($rows as $r) {
    fputcsv($output, [
        $r['category_name'],
        $r['product_name'],
        $r['brand'],
        $r['variant_name'],
        $r['quantity'],
        $r['purchase_price'],
        $r['selling_price'],
        $r['mfd'],
        $r['exp'],
        $r['batch_no'],
        $r['barcode']
    ]);
}

fclose($output);
exit;
?>
